<?php
declare(strict_types=1);

namespace ProductionPortal;

use PDO;
require_once __DIR__.'/notifications.php';
require_once __DIR__.'/saml.php';
require_once __DIR__.'/service-pairing.php';

function connectedServicesSignature(string $clientId, string $keyHash, string $subject, int $expires, string $passwordHash): string
{
    return hash_hmac('sha256', "portal-services-v1\0$clientId\0$keyHash\0$subject\0$expires", $passwordHash);
}

// Called only after client authentication; restrict data to active service grants.
function connectedProfile(PDO $db, string $clientId, string $subject): ?array
{
    initializeProfiles($db);
    initializeEmail($db);
    $stmt = $db->prepare("SELECT COALESCE(e.email, '') AS email, p.first_name, p.last_name, p.avatar, p.avatar_type
        FROM users u JOIN portal_client_users a ON u.id = a.user_id
        LEFT JOIN portal_profiles p ON u.id = p.user_id
        LEFT JOIN portal_account_emails e ON u.id = e.user_id
        WHERE a.client_id = ? AND u.id = ? AND u.active = 1");
    $stmt->execute([$clientId, $subject]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    $avatar = null;
    if (in_array($row['avatar_type'], ['image/png', 'image/jpeg', 'image/webp'], true)
        && is_string($row['avatar']) && $row['avatar'] !== '' && strlen($row['avatar']) <= 5 * 1024 * 1024) {
        $avatar = ['type' => $row['avatar_type'], 'data' => base64_encode($row['avatar'])];
    }
    return ['first_name' => $row['first_name'] ?? '', 'last_name' => $row['last_name'] ?? '',
        'email' => $row['email'] ?? '', 'avatar' => $avatar];
}

function connectedAccounts(PDO $db, string $clientId, string $keyHash): array
{
    initializeProfiles($db);
    initializeEmail($db);
    $stmt = $db->prepare("SELECT CAST(u.id AS TEXT) AS sub, u.username, u.admin AS is_admin,
        COALESCE(NULLIF(TRIM(COALESCE(p.first_name, '') || ' ' || COALESCE(p.last_name, '')), ''), u.username) AS name, p.first_name, p.last_name, COALESCE(e.email, '') AS email,
        CASE WHEN p.avatar IS NOT NULL AND LENGTH(p.avatar) > 0 THEN 1 ELSE 0 END AS avatar_available
        FROM portal_clients c JOIN portal_client_users a ON c.id = a.client_id
        JOIN users u ON a.user_id = u.id LEFT JOIN portal_profiles p ON u.id = p.user_id
        LEFT JOIN portal_account_emails e ON u.id = e.user_id
        WHERE c.id = ? AND c.secret_hash = ? AND u.active = 1 ORDER BY u.id");
    $stmt->execute([$clientId, $keyHash]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// A client may register its SSO callback or the adjacent admin entry as launch target.
// This cannot register a new redirect target or alter another service.
function connectedLaunch(PDO $db, string $id, string $hash, string $callback, mixed $launch): bool
{
    $admin=str_ends_with($callback,'/portal-login')?substr($callback,0,-strlen('portal-login')).'admin':null;
    if (!is_string($launch) || ($launch !== $callback && $launch !== $admin)) return false;
    $stmt = $db->prepare('UPDATE portal_clients SET launch_uri = ? WHERE id = ? AND secret_hash = ? AND callback = ?');
    $stmt->execute([$launch, $id, $hash, $callback]);
    return $stmt->rowCount() === 1;
}

function connectedRequireAdmin(PDO $db,string $id,string $hash): bool
{
    $stmt=$db->prepare('UPDATE portal_clients SET require_admin = 1 WHERE id = ? AND secret_hash = ?
        AND EXISTS (SELECT 1 FROM portal_client_users a JOIN users u ON a.user_id = u.id WHERE a.client_id = portal_clients.id AND u.active = 1 AND u.admin = 1)');
    $stmt->execute([$id,$hash]);return $stmt->rowCount()===1;
}

function connectedApi(string $root, string $file, mixed $endpoint): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $reply = static function (int $status, array $data): never {
        http_response_code($status);
        echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        exit;
    };

    if (empty($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) === 'off') {
        $reply(403, ['error' => 'https_required']);
    }

    try {
        $config = require $file;
        $issuer = httpsUrl($config['portal_url']);
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        if ($endpoint === 'v1' && $method === 'GET') {
            $reply(200, [
                'version' => 1,
                'pairing_supported' => samlAvailable(),
                'issuer' => $issuer,
                'authorization_endpoint' => $issuer,
                'connection_endpoint' => withQuery($issuer, ['api' => 'v1/connection']),
                'exchange_endpoint' => withQuery($issuer, ['api' => 'v1/exchange']),
                'accounts_endpoint' => withQuery($issuer, ['api' => 'v1/accounts']),
                'services_endpoint' => withQuery($issuer, ['api' => 'v1/services']),
                'avatar_endpoint' => withQuery($issuer, ['api' => 'v1/avatar']),
                'profile_endpoint' => withQuery($issuer, ['api' => 'v1/profile']),
            ]);
        }
        if($endpoint==='v1/pairing'){
            if($method!=='POST'){$reply(405,['error'=>'method_not_allowed']);}
            $db=portalDb($root);initializeConnectedServices($db);
            $result=redeemServicePairing($db,$_POST['code']??null,$_POST['verifier']??null,$issuer);
            if(!$result)$reply(400,['error'=>'invalid_grant']);
            $reply(200,$result);
        }
        if (!in_array($endpoint, ['v1/connection', 'v1/exchange', 'v1/accounts', 'v1/services', 'v1/avatar', 'v1/profile', 'v1/saml-session'], true)) {
            $reply(404, ['error' => 'unknown_endpoint']);
        }
        if ($method !== 'POST') {
            header('Allow: POST');
            $reply(405, ['error' => 'method_not_allowed']);
        }
        $id = $_POST['client_id'] ?? null;
        $secret = $_SERVER['HTTP_X_PORTAL_KEY'] ?? null;
        if (!validToken($id) || !validToken($secret)) {
            $reply(401, ['error' => 'invalid_client']);
        }
        $db = portalDb($root);
        initializeConnectedServices($db);
        $client=authenticatedPairingClient($db,$id,$secret);
        if(!$client)$reply(401,['error'=>'invalid_client']);
        $hash=$client['secret_hash']; // Preserve ticket identity and revocation for every credential.
        if ($endpoint === 'v1/accounts') {
            $accounts = connectedAccounts($db, $id, $hash);
            confirmConnectedService($db, $id, $hash, $client['callback']);
            $reply(200, ['issuer' => $issuer, 'client_id' => $id, 'accounts' => $accounts]);
        }
        if ($endpoint === 'v1/profile') {
            $subject = $_POST['sub'] ?? null;
            if (!is_string($subject) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $subject)) {
                $reply(403, ['error' => 'account_not_granted']);
            }
            $profile = connectedProfile($db, $id, $subject);
            if ($profile === null) $reply(403, ['error' => 'account_not_granted']);
            $reply(200, ['issuer' => $issuer, 'client_id' => $id, 'sub' => $subject] + $profile);
        }
        if (in_array($endpoint, ['v1/services', 'v1/avatar'], true)) {
            $subject = $_POST['sub'] ?? null;
            $ticket = $_POST['ticket'] ?? null;
            if (!is_string($subject) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $subject)
                || !is_string($ticket) || !preg_match('/\A([0-9]{1,12})\.([0-9a-f]{64})\z/', $ticket, $parts)
                || (int)$parts[1] <= time()) {
                $reply(403, ['error' => 'invalid_services_ticket']);
            }
            $stmt = $db->prepare('SELECT u.* FROM users u JOIN portal_client_users a ON u.id = a.user_id
                JOIN portal_clients c ON c.id = a.client_id WHERE u.id = ? AND u.active = 1 AND c.id = ? AND c.secret_hash = ?');
            $stmt->execute([$subject, $id, $hash]);
            $account = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            if (!$account || !hash_equals(connectedServicesSignature($id, $hash, $subject, (int)$parts[1], $account['password']), $parts[2])) {
                $reply(403, ['error' => 'invalid_services_ticket']);
            }
            if ($endpoint === 'v1/avatar') {
                initializeProfiles($db);
                $stmt = $db->prepare('SELECT avatar, avatar_type FROM portal_profiles WHERE user_id = ?');
                $stmt->execute([(int)$account['id']]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                $avatar = null;
                if ($row && in_array($row['avatar_type'], ['image/png', 'image/jpeg', 'image/webp'], true)
                    && is_string($row['avatar']) && $row['avatar'] !== '' && strlen($row['avatar']) <= 5 * 1024 * 1024) {
                    $avatar = ['type' => $row['avatar_type'], 'data' => base64_encode($row['avatar'])];
                }
                $reply(200, ['issuer' => $issuer, 'client_id' => $id, 'sub' => $subject, 'avatar' => $avatar]);
            }
            $settings = portalSettings($db);
            $services = [];
            $legacy = $settings['sso_services']['production-cloud'] ?? [];
            if (!empty($account['production-cloud']) && isset($config['apps']['production-cloud']['url'])
                && !in_array('production-cloud', $settings['disabled_sso'], true)) {
                $services[] = ['order_key'=>'sso:production-cloud','name' => $legacy['name'] ?? 'Production Cloud',
                    'url' => ($legacy['url'] ?? '') ?: $config['apps']['production-cloud']['url'], 'icon' => 'cloud'];
            }
            foreach (connectedServices($db, (int)$account['id']) as $service) {
                if ($service['id'] !== $id) $services[] = array_intersect_key($service, array_flip(['order_key', 'name', 'url', 'icon']));
            }
            foreach (linkServicesForUser($db,(int)$account['id']) as $service) {
                $services[] = array_intersect_key($service, array_flip(['name', 'url']))
                    + ['order_key'=>'link:'.$service['id'], 'icon' => $settings['service_icons'][$service['id']] ?? 'globe'];
            }
            $services=sortServiceItems($db,$services);
            foreach($services as &$service){
                $service['launch_url']=withQuery($issuer,['launch'=>$service['order_key']]);
                unset($service['order_key']);
            }
            unset($service);
            $reply(200, ['issuer' => $issuer, 'client_id' => $id, 'services' => $services]);
        }
        if ($endpoint === 'v1/exchange' || $endpoint === 'v1/saml-session') {
            $code = $_POST['code'] ?? null;
            $verifier = $_POST['verifier'] ?? null;
            if (!validToken($code) || ($endpoint === 'v1/exchange' && !validToken($verifier))) {
                $reply(400, ['error' => 'invalid_grant']);
            }
            $subject = $endpoint === 'v1/saml-session'
                ? samlRedeem($db,$id,$hash,$code,$_POST['sub']??null)
                : redeemConnectedGrant($db, $id, $hash, $code, $verifier);
            if ($subject === null) {
                $reply(400, ['error' => 'invalid_grant']);
            }
            confirmConnectedService($db, $id, $hash, $client['callback']);
            $account = portalUser($db, (int) $subject);
            if (!$account) $reply(400, ['error' => 'invalid_grant']);
            initializeProfiles($db);
            $profile = profileFields($db, (int) $subject);
            $name = trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? ''));
            $expires = time() + 8 * 3600;
            $ticket = $expires . '.' . connectedServicesSignature($id, $hash, $subject, $expires, $account['password']);
            $reply(200, ['iss' => $issuer, 'sub' => $subject, 'name' => $name !== '' ? $name : $account['username'],
                'username' => $account['username'], 'services_ticket' => $ticket, 'services_expires' => $expires]);
        }

        if(isset($_POST['application_id'])&&!registerConnectedApplication($db,$id,$hash,$client['callback'],$_POST['application_id']))$reply(400,['error'=>'invalid_application']);
        if(isset($_POST['notify_uri'])&&!registerConnectedNotification($db,$id,$client['callback'],$_POST['notify_uri'],$_POST['notify_token']??null))$reply(400,['error'=>'invalid_notify_uri']);
        if(($_POST['require_admin']??'')==='1'&&!connectedRequireAdmin($db,$id,$hash))$reply(400,['error'=>'admin_required']);
        if (array_key_exists('launch_uri', $_POST)
            && !connectedLaunch($db, $id, $hash, $client['callback'], $_POST['launch_uri'])) {
            $reply(400, ['error' => 'invalid_launch_uri']);
        }
        $settings = portalSettings($db);
        $design = $settings['design'];
        confirmConnectedService($db, $id, $hash, $client['callback']);
        $reply(200, [
            'version' => 1, 'issuer' => $issuer, 'client_id' => $id, 'redirect_uri' => $client['callback'],
            'saml' => samlConfiguration($db,$issuer,$client['saml_entity_id']??('urn:production-portal:service:'.$id),$client['callback']),
            'notify_uri' => isset($_POST['notify_uri']) ? $_POST['notify_uri'] : null,
            'launch_uri' => $_POST['launch_uri'] ?? null,
            'branding' => [
                'company_name' => $design['company_name'],
                'primary_color' => $design['primary_color'],
                'header_color' => $design['header_color'],
                'theme' => $design['theme'],
                'logo_url' => $settings['has_logo'] ? rtrim(dirname($issuer), '/') . '/brand-logo.php' : null,
            ],
        ]);
    } catch (\Throwable $exception) {
        error_log('Production Portal API: ' . get_class($exception));
        $reply(503, ['error' => 'temporarily_unavailable']);
    }
}
