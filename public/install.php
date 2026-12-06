<?php
declare(strict_types=1);

use function ProductionPortal\{installationConfig, installationPrerequisites, saveInstallation};

ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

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
require $root . '/src/oidc.php';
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

// Only trust authentication results supplied by the webserver after a password check.
$serverProtected = ($_SERVER['AUTH_TYPE'] ?? '') === 'Basic' && !empty($_SERVER['REMOTE_USER']);
$checks = installationPrerequisites($root);
$checks['Geschützter Einrichtungszugang'] = $serverProtected;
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
            saveInstallation($configFile, $config);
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

$callback = 'https://' . ($_SERVER['HTTP_HOST'] ?? '') . dirname($_SERVER['SCRIPT_NAME'] ?? '/install.php');
$callback = rtrim($callback, '/') . '/index.php?action=login';
$fields = [
    'issuer' => ['Auth0-Issuer', 'url', '', 'https://dein-tenant.eu.auth0.com/'],
    'client_id' => ['Client-ID des Portals', 'text', '', ''],
    'redirect_uri' => ['Allowed Callback URL des Portals', 'url', $callback, ''],
    'stromplaner' => ['Stromplaner · SSO-Adresse', 'url', '', 'https://stromplaner.example.org/sso'],
    'production-cloud' => ['Production Cloud · SSO-Adresse', 'url', '', 'https://cloud.example.org/index.php?page=sso'],
];
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Produktionsportal einrichten</title>
<link rel="stylesheet" href="portal.css">
</head>
<body>
<header class="shell"><span class="brand"><span aria-hidden="true">▦</span> Produktionsportal</span></header>
<main class="shell">
    <h1>Portal einrichten</h1>
    <div class="setup-grid">
        <section class="setup-panel" aria-labelledby="check-title">
            <h2 id="check-title">Serverprüfung</h2>
            <ul class="setup-checks">
                <?php foreach ($checks as $label => $ok): ?>
                    <li><span class="<?= $ok ? 'check-ok' : 'check-open' ?>"><?= $ok ? 'Bereit' : 'Fehlt' ?></span> <?= e($label) ?></li>
                <?php endforeach ?>
            </ul>
            <?php if (!$checks['Geschützter Einrichtungszugang']): ?>
                <p>Aktiviere für <code>public/</code> den Verzeichnisschutz in konsoleH und öffne das Portal erneut.</p>
            <?php elseif ($serverProtected): ?>
                <p>Der Verzeichnisschutz ist aktiv. Nach dem Speichern kannst du ihn in konsoleH wieder entfernen.</p>
            <?php endif ?>
        </section>
        <section class="setup-panel" aria-labelledby="auth-title">
            <h2 id="auth-title">Anmeldung und Anwendungen</h2>
            <p>Übernimm den Issuer, die Client-ID und das Secret aus der Auth0-Anwendung für das Portal. Hinterlege dort die hier angezeigte Callback-URL.</p>
            <?php if ($error): ?><p role="alert" class="notice"><?= e($error) ?></p><?php endif ?>
            <?php if (!$ready): ?><p>Die Eingabe wird verfügbar, sobald die Serverprüfung abgeschlossen ist.</p><?php endif ?>
            <form method="post" action="install.php" class="setup-form">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <fieldset <?= $ready ? '' : 'disabled' ?>>
                    <?php foreach ($fields as $name => [$label, $type, $default, $placeholder]): ?>
                        <?php $value = $isPost && is_string($_POST[$name] ?? null) ? substr($_POST[$name], 0, 2048) : $default; ?>
                        <label><?= e($label) ?>
                            <input name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>" placeholder="<?= e($placeholder) ?>" required maxlength="2048" spellcheck="false">
                        </label>
                    <?php endforeach ?>
                    <label>Client-Secret des Portals<input type="password" name="client_secret" autocomplete="new-password" required maxlength="2048"></label>
                    <button class="primary" type="submit">Portal speichern und öffnen</button>
                </fieldset>
            </form>
        </section>
    </div>
</main>
</body>
</html>
