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
$styleNonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: style-src 'self' 'nonce-$styleNonce'; default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; img-src 'self' data:");
if (empty($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) === 'off') { http_response_code(403); exit('Bitte HTTPS verwenden.'); }
$file = dirname(__DIR__) . '/config.local.php';
if (!is_file($file)) { header('Location: install.php',true,303); exit; }
session_name('production_portal');
session_start(['use_strict_mode'=>1,'cookie_secure'=>1,'cookie_httponly'=>1,'cookie_samesite'=>'Lax']);
$_SESSION['csrf'] ??= token();
$async = ($_SERVER['HTTP_X_PORTAL_ASYNC'] ?? '') === '1' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
function passwordReply(int $status, array $data): never {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_THROW_ON_ERROR); exit;
}
$error=null; $notice=null; $link=null; $design=ProductionPortal\defaultDesign(); $hasLogo=false;
try {
    $config = require $file;
    $db=portalDb(dirname(__DIR__)); initializeRememberedLogins($db); initializeEmail($db);
    $settings=ProductionPortal\portalSettings($db);$design=$settings['design'];$hasLogo=$settings['has_logo'];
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
require_once dirname(__DIR__).'/src/saml-view.php';
header('Content-Type: text/html; charset=utf-8');
echo ProductionPortal\portalPasswordPage($styleNonce,$design,$hasLogo,[
    'set'=>$link!==null,'csrf'=>$_SESSION['csrf'],'error'=>$error,'notice'=>$notice,
    'email'=>is_string($_POST['email']??null) && strlen($_POST['email'])<=254?$_POST['email']:''
]);
