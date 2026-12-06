<?php
declare(strict_types=1);

namespace ProductionPortal;

use PDO;

function connectedServicesSignature(string $clientId, string $keyHash, string $subject, int $expires, string $passwordHash): string
{
    return hash_hmac('sha256', "portal-services-v1\0$clientId\0$keyHash\0$subject\0$expires", $passwordHash);
}

function connectedApi(string $root, string $file, mixed $endpoint): never
{
    header('Content-Type: application/json; charset=utf-8');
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
                'issuer' => $issuer,
                'authorization_endpoint' => $issuer,
                'connection_endpoint' => withQuery($issuer, ['api' => 'v1/connection']),
                'exchange_endpoint' => withQuery($issuer, ['api' => 'v1/exchange']),
                'accounts_endpoint' => withQuery($issuer, ['api' => 'v1/accounts']),
                'services_endpoint' => withQuery($issuer, ['api' => 'v1/services']),
                'avatar_endpoint' => withQuery($issuer, ['api' => 'v1/avatar']),
            ]);
        }
        if (!in_array($endpoint, ['v1/connection', 'v1/exchange', 'v1/accounts', 'v1/services', 'v1/avatar'], true)) {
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
        $stmt = $db->prepare('SELECT secret_hash, callback FROM portal_clients WHERE id = ?');
        $stmt->execute([$id]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        $hash = hash('sha256', $secret);
        if (!$client || !hash_equals($client['secret_hash'], $hash)) {
            $reply(401, ['error' => 'invalid_client']);
        }
        if ($endpoint === 'v1/accounts') {
            initializeProfiles($db);
            $stmt = $db->prepare("SELECT CAST(u.id AS TEXT) AS sub, u.username,
                COALESCE(NULLIF(TRIM(COALESCE(p.first_name, '') || ' ' || COALESCE(p.last_name, '')), ''), u.username) AS name
                FROM portal_clients c JOIN portal_client_users a ON c.id = a.client_id
                JOIN users u ON a.user_id = u.id LEFT JOIN portal_profiles p ON u.id = p.user_id
                WHERE c.id = ? AND c.secret_hash = ? AND u.active = 1 ORDER BY u.id");
            $stmt->execute([$id, $hash]);
            $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
            confirmConnectedService($db, $id, $hash, $client['callback']);
            $reply(200, ['issuer' => $issuer, 'client_id' => $id, 'accounts' => $accounts]);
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
                $services[] = ['name' => $legacy['name'] ?? 'Production Cloud',
                    'url' => ($legacy['url'] ?? '') ?: $config['apps']['production-cloud']['url'], 'icon' => 'cloud'];
            }
            foreach (connectedServices($db, (int)$account['id']) as $service) {
                if ($service['id'] !== $id) $services[] = array_intersect_key($service, array_flip(['name', 'url', 'icon']));
            }
            foreach ($settings['services'] as $service) {
                $services[] = array_intersect_key($service, array_flip(['name', 'url']))
                    + ['icon' => $settings['service_icons'][$service['id']] ?? 'globe'];
            }
            $reply(200, ['issuer' => $issuer, 'client_id' => $id, 'services' => $services]);
        }
        if ($endpoint === 'v1/exchange') {
            $code = $_POST['code'] ?? null;
            $verifier = $_POST['verifier'] ?? null;
            if (!validToken($code) || !validToken($verifier)) {
                $reply(400, ['error' => 'invalid_grant']);
            }
            $subject = redeemConnectedGrant($db, $id, $hash, $code, $verifier);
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

        $settings = portalSettings($db);
        $design = $settings['design'];
        confirmConnectedService($db, $id, $hash, $client['callback']);
        $reply(200, [
            'version' => 1, 'issuer' => $issuer, 'client_id' => $id, 'redirect_uri' => $client['callback'],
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
