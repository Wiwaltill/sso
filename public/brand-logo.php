<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
require_once dirname(__DIR__) . '/src/portal-updater/maintenance.php';
PortalSuiteUpdater\maintenance(dirname(__DIR__).'/.portal-updater', false, 'index.php?page=updates');


use function ProductionPortal\portalDb;

require dirname(__DIR__) . '/src/local.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");

try {
    $root = dirname(__DIR__);
    $row = is_file($root . '/portal.sqlite') ? portalDb($root)
        ->query('SELECT logo, logo_type FROM portal_design WHERE id = 1')->fetch(PDO::FETCH_ASSOC) : false;
    if ($row && in_array($row['logo_type'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
        header('Content-Type: ' . $row['logo_type']);
        echo $row['logo'];
        exit;
    }
} catch (Throwable) {
    // The portal may not have stored a design yet.
}
http_response_code(404);
