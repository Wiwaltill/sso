<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
require_once dirname(__DIR__) . '/src/portal-updater/maintenance.php';
PortalSuiteUpdater\maintenance(dirname(__DIR__).'/.portal-updater', false, 'index.php?page=updates');

use function ProductionPortal\{portalDb, token, validToken, initializeRememberedLogins, initializeEmail, emailAddress, allowEmailRequest, deliverPasswordLink, passwordLinkAccount, redeemPasswordLink};
require dirname(__DIR__) . '/src/local.php';
require dirname(__DIR__) . '/src/settings.php';
require dirname(__DIR__) . '/src/auth.php';
require dirname(__DIR__) . '/src/email.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; img-src 'self' data:");
if (empty($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) === 'off') { http_response_code(403); exit('Bitte HTTPS verwenden.'); }
$file = dirname(__DIR__) . '/config.local.php';
if (!is_file($file)) { header('Location: install.php',true,303); exit; }
session_name('production_portal');
session_start(['use_strict_mode'=>1,'cookie_secure'=>1,'cookie_httponly'=>1,'cookie_samesite'=>'Lax']);
$_SESSION['csrf'] ??= token();
function e(string $value): string { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
$async = ($_SERVER['HTTP_X_PORTAL_ASYNC'] ?? '') === '1' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
function passwordReply(int $status, array $data): never {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_THROW_ON_ERROR); exit;
}
$error=null; $notice=null; $link=null; $companyName='';
try {
    $config = require $file;
    $db=portalDb(dirname(__DIR__)); initializeRememberedLogins($db); initializeEmail($db);
    $companyName=ProductionPortal\portalSettings($db)['design']['company_name'];
    if (isset($_GET['token'])) {
        $_SESSION['password_link'] = validToken($_GET['token']) ? $_GET['token'] : '';
        header('Location: password.php?set=1',true,303); exit;
    }
    if (isset($_GET['set'])) {
        $link=passwordLinkAccount($db,$_SESSION['password_link'] ?? null);
        if (!$link) $error='Der Link ist ungültig oder abgelaufen. Bitte einen neuen Link anfordern.';
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST') {
        if (!validToken($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])) throw new InvalidArgumentException('Bitte die Seite neu laden und erneut versuchen.');
        if (($_POST['action'] ?? '')==='set') {
            redeemPasswordLink($db,$_SESSION['password_link'] ?? null,$_POST);
            unset($_SESSION['password_link']);
            $_SESSION['notice']='Passwort gespeichert. Du kannst dich jetzt anmelden.';
            if ($async) passwordReply(200, ['message'=>$_SESSION['notice'],'navigate'=>true,'destination'=>'index.php']);
            header('Location: index.php',true,303); exit;
        } elseif (($_POST['action'] ?? '')==='request') {
            // Same response for missing, inactive, rate-limited accounts and delivery errors.
            if (allowEmailRequest($db,'reset-ip:'.($_SERVER['REMOTE_ADDR'] ?? ''),10)) {
                try {
                    $email=emailAddress($_POST['email'] ?? null);
                    if (allowEmailRequest($db,'reset-email:'.$email,3)) {
                        $stmt=$db->prepare('SELECT u.id FROM users u JOIN portal_account_emails e ON e.user_id=u.id WHERE e.email=? AND u.active=1');
                        $stmt->execute([$email]); $id=$stmt->fetchColumn(); $stmt->closeCursor();
                        if ($id) deliverPasswordLink($db,$config,(int)$id,'reset');
                    }
                } catch (Throwable $e) { error_log('Production Portal password email: request not completed'); }
            }
            $notice='Falls ein aktives Konto mit dieser E-Mail-Adresse existiert, erhältst du eine E-Mail mit einem Link zur Passwortvergabe.';
        } else throw new InvalidArgumentException('Ungültige Anfrage.');
    }
} catch (InvalidArgumentException $e) { $error=$e->getMessage(); http_response_code(422); }
catch (Throwable $e) { $error='Das Portal ist derzeit nicht verfügbar.'; http_response_code(503); error_log('Production Portal password: '.get_class($e)); }
if ($async) passwordReply($error ? (http_response_code() ?: 422) : 200, ['message'=>$error ?? $notice ?? 'Anfrage verarbeitet.','csrf'=>$_SESSION['csrf'],'navigate'=>false]);
?>
<!doctype html>
<html lang="de" data-default-theme="system"><head><link rel="stylesheet" href="suite-ui.css?v=<?= (int) filemtime(__DIR__ . '/suite-ui.css') ?>"><script src="suite-ui.js?v=<?= (int) filemtime(__DIR__ . '/suite-ui.js') ?>" defer></script><link rel="stylesheet" href="password-visibility.css?v=2"><script src="password-visibility.js?v=2" defer></script><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e('Passwort vergeben · Produktionsportal' . ($companyName !== '' ? ' · ' . $companyName : '')) ?></title><link rel="icon" type="image/png" sizes="32x32" href="assets/portal-tab.png?v=2"><script src="toast.js?v=<?= (int) filemtime(__DIR__ . '/toast.js') ?>" defer></script>
<script src="async-forms.js?v=<?= (int) filemtime(__DIR__ . '/async-forms.js') ?>" defer></script><script src="theme.js"></script><link rel="stylesheet" href="assets/bootstrap/bootstrap.min.css"><link rel="stylesheet" href="assets/bootstrap-icons/bootstrap-icons.css"><link rel="stylesheet" href="portal.css?v=<?= (int) filemtime(__DIR__ . '/portal.css') ?>"></head>
<body><main class="container py-5"><section class="card shadow-sm mx-auto portal-login"><div class="card-body p-4">
<h1 class="h4 mb-3"><?= $link ? 'Passwort festlegen' : 'Passwort vergessen?' ?></h1>
<?php if ($error): ?><div data-initial-toast data-type="danger" class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<?php if ($notice): ?><div data-initial-toast data-type="success" class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif ?>
<?php if ($link): ?>
<form method="post" action="password.php?set=1" class="vstack gap-3">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="set">
<p class="text-body-secondary mb-0">Mindestens 12 Zeichen, höchstens 72 Bytes.</p>
<label class="form-label mb-0">Neues Passwort<input class="form-control" type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<label class="form-label mb-0">Passwort wiederholen<input class="form-control" type="password" name="password_repeat" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<button class="btn btn-primary align-self-start"><i class="bi bi-floppy-fill me-1" aria-hidden="true"></i>Passwort speichern</button>
</form>
<?php else: ?>
<form method="post" action="password.php" class="vstack gap-3">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="request">
<label class="form-label mb-0">E-Mail-Adresse<input class="form-control" type="email" name="email" maxlength="254" autocomplete="email" required></label>
<button class="btn btn-primary align-self-start"><i class="bi bi-envelope-fill me-1" aria-hidden="true"></i>Link anfordern</button>
</form>
<?php endif ?>
<a class="d-inline-block mt-3" href="index.php">Zur Anmeldung</a>
</div></section></main><?php require dirname(__DIR__) . '/src/footer.php'; ?>
</body></html>
