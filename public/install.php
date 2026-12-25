<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
require_once dirname(__DIR__) . '/src/portal-updater/maintenance.php';
PortalSuiteUpdater\maintenance(dirname(__DIR__).'/.portal-updater', false, 'index.php?page=updates');


use function ProductionPortal\{installationConfig, installationPrerequisites, saveInstallation};

ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; img-src 'self' data:");

$root = dirname(__DIR__);
$configFile = $root . '/config.local.php';
if (file_exists($configFile) || is_link($configFile)) {
    header('Location: index.php', true, 303);
    exit;
}
if (empty($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) === 'off') {
    http_response_code(403);
    echo 'Bitte öffne den Einrichtungsassistenten über HTTPS.';
    exit;
}
require $root . '/src/local.php';
require $root . '/src/install.php';

session_name('production_portal_setup');
session_start([
    'use_strict_mode' => 1,
    'cookie_httponly' => 1,
    'cookie_secure' => 1,
    'cookie_samesite' => 'Strict',
]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$checks = installationPrerequisites($root);
$ready = !in_array(false, $checks, true);
$error = null;
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($isPost) {
    $csrf = $_POST['csrf'] ?? null;
    if (!$ready) {
        http_response_code(503);
        $error = 'Prüfe zuerst die Voraussetzungen.';
    } elseif (!is_string($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
        http_response_code(403);
        $error = 'Die Sitzung ist ungültig. Lade die Seite neu und versuche es erneut.';
    } else {
        try {
            $config = installationConfig($_POST);
            $username = ProductionPortal\username(is_string($_POST['username'] ?? null) ? $_POST['username'] : '');
            $hash = ProductionPortal\passwordHash(is_string($_POST['password'] ?? null) ? $_POST['password'] : '');
            $mask = umask(0077);
            try {
                $lock = fopen($root . '/.portal-install.lock', 'c');
            } finally {
                umask($mask);
            }
            if (!$lock || !flock($lock, LOCK_EX)) {
                throw new RuntimeException('Die Installation konnte nicht gesperrt werden.');
            }
            try {
                clearstatcache(true, $configFile);
                if (!file_exists($configFile) && !is_link($configFile)) {
                    ProductionPortal\initializePortal($root, $username, $hash);
                    saveInstallation($configFile, $config);
                }
            } finally {
                fclose($lock);
            }
            $_SESSION = [];
            session_destroy();
            header('Location: index.php', true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            http_response_code(500);
            error_log('Production Portal setup: ' . get_class($exception) . ': ' . $exception->getMessage());
            $error = 'Die Konfiguration konnte nicht gespeichert werden. Prüfe die Schreibrechte des privaten Portalverzeichnisses und das PHP-Fehlerprotokoll.';
        }
    }
}

$portalUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? '') . dirname($_SERVER['SCRIPT_NAME'] ?? '/install.php');
$portalUrl = rtrim($portalUrl, '/') . '/index.php';
$fields = [
    'portal_url' => ['HTTPS-Adresse des Portals', 'url', $portalUrl, ''],
    'username' => ['Administrator-Benutzername', 'text', '', ''],
    'production-cloud' => ['Production Cloud · SSO-Adresse', 'url', '', 'https://cloud.example.org/index.php?page=sso'],
];
?>
<!doctype html>
<html lang="de">
<head><link rel="stylesheet" href="suite-ui.css?v=<?= (int) filemtime(__DIR__ . '/suite-ui.css') ?>"><script src="suite-ui.js?v=<?= (int) filemtime(__DIR__ . '/suite-ui.js') ?>" defer></script><link rel="stylesheet" href="password-visibility.css?v=2"><script src="password-visibility.js?v=2" defer></script>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Einrichtung · Produktionsportal</title><link rel="icon" type="image/png" sizes="32x32" href="assets/portal-tab.png?v=2">
<script src="toast.js?v=<?= (int) filemtime(__DIR__ . '/toast.js') ?>" defer></script>
<script src="theme.js"></script>
<link rel="stylesheet" href="assets/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="assets/bootstrap-icons/bootstrap-icons.css">
<link rel="stylesheet" href="portal.css?v=<?= (int) filemtime(__DIR__ . '/portal.css') ?>">
</head>
<body>
<header class="navbar sticky-top shadow-sm portal-navbar"><div class="container portal-container"><span class="navbar-brand">Produktionsportal</span></div></header>
<main class="container portal-container py-4">
    <h1 class="h3 mb-4">Portal einrichten</h1>
    <div class="row g-3 align-items-start">
        <section class="col-md-5" aria-labelledby="check-title"><div class="card shadow-sm"><div class="card-body">
            <h2 class="h5" id="check-title">Serverprüfung</h2>
            <ul class="list-unstyled vstack gap-2 mb-0">
                <?php foreach ($checks as $label => $ok): ?>
                    <li><span class="<?= $ok ? 'badge text-bg-success' : 'badge text-bg-warning' ?>"><?= $ok ? 'Bereit' : 'Fehlt' ?></span> <?= e($label) ?></li>
                <?php endforeach ?>
            </ul>
        </div></div></section>
        <section class="col-md-7" aria-labelledby="auth-title"><div class="card shadow-sm"><div class="card-body">
            <h2 class="h5" id="auth-title">Anmeldung und Anwendungen</h2>
            <p>Lege das erste Administratorkonto an und trage die SSO-Adressen der beiden Apps ein.</p>
            <?php if ($error): ?><p data-initial-toast data-type="danger" role="alert" class="alert alert-danger"><?= e($error) ?></p><?php endif ?>
            <?php if (!$ready): ?><p>Die Eingabe wird verfügbar, sobald die Serverprüfung abgeschlossen ist.</p><?php endif ?>
            <form method="post" action="install.php">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <fieldset class="vstack gap-3" <?=  $ready ? '' : 'disabled' ?>>
                    <?php foreach ($fields as $name => [$label, $type, $default, $placeholder]): ?>
                        <?php $value = $isPost && is_string($_POST[$name] ?? null) ? substr($_POST[$name], 0, 2048) : $default; ?>
                        <label class="form-label mb-0"><?= e($label) ?>
                            <input class="form-control" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>" placeholder="<?= e($placeholder) ?>" required maxlength="2048" spellcheck="false">
                        </label>
                    <?php endforeach ?>
                    <label class="form-label mb-0">Administrator-Passwort<input class="form-control" type="password" name="password" autocomplete="new-password" required minlength="12" maxlength="72"></label>
                    <button class="btn btn-primary align-self-start" type="submit"><i class="bi bi-floppy-fill service-icon me-1" aria-hidden="true"></i>Portal speichern und öffnen</button>
                </fieldset>
            </form>
        </div></div></section>
    </div>
</main>
<?php require dirname(__DIR__) . '/src/footer.php'; ?>
</body>
</html>
