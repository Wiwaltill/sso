<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
require_once dirname(__DIR__) . '/src/portal-updater/maintenance.php';
PortalSuiteUpdater\maintenance(dirname(__DIR__).'/.portal-updater', false, 'index.php?page=updates');


use function ProductionPortal\{portalDb, portalUser};

require dirname(__DIR__) . '/src/local.php';
require dirname(__DIR__) . '/src/auth.php';
require dirname(__DIR__) . '/src/sessions.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");

session_name('production_portal');
session_start([
    'use_strict_mode' => 1,
    'cookie_httponly' => 1,
    'cookie_secure' => 1,
    'cookie_samesite' => 'Lax',
    'read_and_close' => true,
]);

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
try {
    $root = dirname(__DIR__);
    if ($id && ($_SESSION['expires'] ?? 0) > time() && is_file($root . '/portal.sqlite')) {
        $db = portalDb($root);
        $viewer = portalUser($db, (int) $_SESSION['user_id']);
        if ($viewer && ($id === (int) $viewer['id'] || !empty($viewer['admin']))
            && hash_equals($_SESSION['credential'] ?? '', hash('sha256', $viewer['password']))
            && ProductionPortal\validPortalSession($db,$viewer,false)) {
            $stmt = $db->prepare('SELECT avatar, avatar_type FROM portal_profiles WHERE user_id = ?');
            $stmt->execute([$id]);
            $avatar = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($avatar && in_array($avatar['avatar_type'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
                header('Content-Type: ' . $avatar['avatar_type']);
                echo $avatar['avatar'];
                exit;
            }
        }
    }
} catch (Throwable $exception) {
    error_log('Production Portal avatar: ' . get_class($exception));
}
http_response_code(404);
