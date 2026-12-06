<?php
declare(strict_types=1);

namespace ProductionPortal;

use PDO;

function createStromplanerKey(PDO $db): string
{
    $key = token();
    $stmt = $db->prepare("INSERT INTO portal_integration_keys (app, secret_hash) SELECT 'stromplaner', ?
        WHERE NOT EXISTS (SELECT 1 FROM portal_disabled_sso WHERE app = 'stromplaner')
        ON CONFLICT(app) DO UPDATE SET secret_hash = excluded.secret_hash");
    $stmt->execute([hash('sha256', $key)]);
    if ($stmt->rowCount() !== 1) {
        throw new \InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
    }
    return $key;
}

function stromplanerIntegration(string $root, string $configFile): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    $reply = static function (int $status, array $result): never {
        http_response_code($status);
        echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        exit;
    };

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        $reply(405, ['error' => 'method_not_allowed']);
    }
    $key = $_SERVER['HTTP_X_PORTAL_KEY'] ?? null;
    if (!validToken($key)) $reply(401, ['error' => 'invalid_key']);

    try {
        $db = portalDb($root);
        $expected = $db->query("SELECT secret_hash FROM portal_integration_keys WHERE app = 'stromplaner'")->fetchColumn();
        if (!is_string($expected) || !hash_equals($expected, hash('sha256', $key))) {
            $reply(401, ['error' => 'invalid_key']);
        }

        $settings = portalSettings($db);
        if (in_array('stromplaner', $settings['disabled_sso'], true)) {
            $reply(403, ['error' => 'dienst_deaktiviert']);
        }

        switch ($_GET['integration']) {
            case 'connection':
                $config = require $configFile;
                $url = $settings['sso_callbacks']['stromplaner'] ?? $config['apps']['stromplaner']['url'];
                $reply(200, ['callback' => httpsUrl($url)]);
            case 'accounts':
                $accounts = $db->query('SELECT id, username FROM users WHERE active = 1 AND stromplaner = 1 ORDER BY username')
                    ->fetchAll(PDO::FETCH_ASSOC);
                $reply(200, ['accounts' => $accounts]);
            case 'design':
                $reply(200, [
                    'primary_color' => $settings['design']['primary_color'],
                    'header_color' => $settings['design']['header_color'],
                    'has_logo' => $settings['has_logo'],
                ]);
            case 'logo':
                $row = $db->query('SELECT logo, logo_type FROM portal_design WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
                if (empty($row['logo']) || !in_array($row['logo_type'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
                    $reply(404, ['error' => 'kein_logo']);
                }
                $reply(200, ['type' => $row['logo_type'], 'content' => base64_encode($row['logo'])]);
            case 'redeem':
                $payload = json_decode(file_get_contents('php://input', false, null, 0, 2048), true);
                if (!validToken($payload['code'] ?? null) || !validToken($payload['verifier'] ?? null)) {
                    $reply(400, ['error' => 'ungültiger_code']);
                }
                $stmt = $db->prepare("DELETE FROM grants WHERE code = ? AND app = 'stromplaner'
                    AND challenge = ? AND expires > ? RETURNING user_id");
                $stmt->execute([hash('sha256', $payload['code']), hash('sha256', $payload['verifier']), time()]);
                $subject = $stmt->fetchColumn();
                $stmt->closeCursor();
                $account = $subject ? portalUser($db, (int)$subject) : null;
                if (empty($account['stromplaner'])) $reply(403, ['error' => 'anmeldung_abgelehnt']);
                $reply(200, ['subject' => (int)$subject]);
            default:
                $reply(404, ['error' => 'unbekannte_aktion']);
        }
    } catch (\Throwable $exception) {
        error_log('Stromplaner-Schnittstelle: ' . get_class($exception));
        $reply(503, ['error' => 'schnittstelle_nicht_verfügbar']);
    }
}
