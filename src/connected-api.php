<?php
declare(strict_types=1);

namespace ProductionPortal;

use PDO;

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
            ]);
        }
        if (!in_array($endpoint, ['v1/connection', 'v1/exchange'], true)) {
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
            $reply(200, ['iss' => $issuer, 'sub' => $subject]);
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
