<?php
declare(strict_types=1);
namespace ProductionPortal;

function samlPostPolicy(string $acs,string $nonce): string
{
    // CSP source paths cannot constrain a query; the signed, registered ACS stays exact.
    $target=explode('?',$acs,2)[0];
    return "default-src 'none'; script-src 'self' 'nonce-$nonce'; style-src 'self' 'nonce-$nonce'; img-src 'self' data:; font-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action $target";
}

function samlPostPage(string $acs,string $xml,string $relay,string $nonce,array $design,bool $hasLogo,string $service): string
{
    return portalTransferPage($acs,$xml,$relay,$nonce,$design,$hasLogo,$service);
}

/** A launch target must come from the current user's authorized service cards. */
function serviceLaunchPage(string $target,string $nonce,array $design,bool $hasLogo,string $service): string
{
    return portalTransferPage(httpsUrl($target),null,'',$nonce,$design,$hasLogo,$service);
}

function samlFailure(string $message,int $status,array $design,bool $hasLogo,bool $expired=false): never
{
    $nonce=base64_encode(random_bytes(24));
    http_response_code($status>=400 && $status<=599?$status:500);
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'nonce-$nonce'; img-src 'self' data:; font-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
    header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
    echo samlErrorPage($message,$status,$nonce,$design,$hasLogo,$expired);
    exit;
}

function samlErrorPage(string $message,int $status,string $nonce,array $design,bool $hasLogo,bool $expired=false): string
{
    return portalTransferPage('',null,'',$nonce,$design,$hasLogo,'',['failure'=>[
        'title'=>$expired?'Anmeldung abgelaufen':($status===403?'Zugriff verweigert':'Anmeldung nicht möglich'),
        'icon'=>$expired?'hourglass-split':($status===403?'shield-lock-fill':'exclamation-triangle-fill'),
        'message'=>$message
    ]]);
}

function portalLogoutPage(bool $authenticated,string $nonce,array $design,bool $hasLogo,string $csrf,array $details=[]): string
{
    return portalTransferPage('',null,'',$nonce,$design,$hasLogo,'',['logout'=>[
        'authenticated'=>$authenticated,'csrf'=>$csrf
    ]+$details]);
}

function portalLoginPage(string $nonce,array $design,bool $hasLogo,array $login): string
{
    return portalTransferPage('',null,'',$nonce,$design,$hasLogo,'',['login'=>$login]);
}

function portalPasswordPage(string $nonce,array $design,bool $hasLogo,array $password): string
{
    return portalTransferPage('',null,'',$nonce,$design,$hasLogo,'',['password'=>$password]);
}

function portalTransferPage(string $acs,?string $xml,string $relay,string $nonce,array $design,bool $hasLogo,string $service,array $state=[]): string
{
    $consent=$state['consent']??null;
    $failure=$state['failure']??null;
    $logout=$state['logout']??null;
    $login=$state['login']??null;
    $password=$state['password']??null;
    $passwordPage=$password!==null;
    $signin=$login!==null;
    $signout=$logout!==null;
    $failed=$failure!==null;
    $confirm=$consent!==null;
    $launch=$xml===null;
    $heading=match(true){
        $failed=>$failure['title'],
        $signout=>!empty($logout['progress'])?'Dienste werden abgemeldet':($logout['authenticated']?'Abmeldung bestätigen':'Du bist abgemeldet.'),
        $passwordPage=>$password['set']?'Passwort festlegen':'Passwort vergessen?',
        $signin=>!empty($login['mfa'])?'Anmeldung bestätigen':'Anmelden',
        $confirm=>'Anmeldung bestätigen',
        $launch=>'Dienst wird geöffnet',
        default=>'Anmeldung erfolgreich'
    };
    $icon=$failed?$failure['icon']:($passwordPage?($password['set']?'key-fill':'envelope-fill'):($signout?'box-arrow-right':'box-arrow-in-right'));
    $pageTitle=match(true){
        $failed=>$heading,
        $signout=>'Abmelden',
        $passwordPage=>$heading,
        $signin=>!empty($login['mfa'])?'Anmeldung bestätigen':'Anmelden',
        $confirm=>'Anmeldung bestätigen',
        $launch=>'Dienst öffnen',
        default=>'Anmeldung fortsetzen'
    };
    $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $assets=rtrim(dirname($_SERVER['SCRIPT_NAME']??'/index.php'),'/').'/';
    $primary=preg_match('/\A#[a-f0-9]{6}\z/i',$design['primary_color']??'')?$design['primary_color']:'#0d6efd';
    $header=preg_match('/\A#[a-f0-9]{6}\z/i',$design['header_color']??'')?$design['header_color']:'#0d6efd';
    $theme=in_array($design['theme']??'', ['system','light','dark'],true)?$design['theme']:'system';
    $company=$design['company_name']??'';
    ob_start(); ?>
<!doctype html><html lang="de" data-default-theme="<?= $theme ?>" data-bs-theme="<?= $theme==='dark'?'dark':'light' ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= $e($pageTitle) ?> · Produktionsportal<?= $company!==''?' · '.$e($company):'' ?></title>
<link rel="icon" href="<?= $e($assets) ?>assets/portal-tab.png"><link rel="stylesheet" href="<?= $e($assets) ?>assets/bootstrap/bootstrap.min.css"><link rel="stylesheet" href="<?= $e($assets) ?>assets/bootstrap-icons/bootstrap-icons.css"><link rel="stylesheet" href="<?= $e($assets) ?>portal.css">
<script src="<?= $e($assets) ?>theme.js"></script>
<?php if($signin||$passwordPage): ?>
<link rel="stylesheet" href="<?= $e($assets) ?>password-visibility.css?v=2">
<script src="<?= $e($assets) ?>password-visibility.js?v=2" defer></script>
<?php if($signin): ?><script src="<?= $e($assets) ?>login-return.js" defer></script><?php endif ?>
<script src="<?= $e($assets) ?>toast.js?v=<?= (int)filemtime(__DIR__.'/../public/toast.js') ?>" defer></script>
<script src="<?= $e($assets) ?>async-forms.js?v=<?= (int)filemtime(__DIR__.'/../public/async-forms.js') ?>" defer></script>
<?php endif ?>
<style nonce="<?= $e($nonce) ?>">:root{--portal-primary:<?= $primary ?>;--portal-primary-rgb:<?= implode(', ',array_map('hexdec',str_split(substr($primary,1),2))) ?>;--portal-primary-ink:<?= brandInk($primary) ?>;--portal-header:<?= $header ?>;--portal-header-ink:<?= brandInk($header) ?>}</style>
</head><body class="d-flex flex-column min-vh-100"><header class="portal-navbar shadow-sm py-3"><div class="container d-flex align-items-center gap-2 text-break">
<div class="navbar-brand suite-brand"><?php require_once __DIR__.'/portal-updater/brand.php'; \PortalSuiteUi\brand($company,$hasLogo?$assets.'brand-logo.php':'','Produktionsportal',$assets.'assets/portal.svg'); ?></div></div></header>
<main class="container py-5 flex-grow-1"><section class="card shadow-sm mx-auto <?= $confirm?'portal-consent':'portal-login' ?>"<?= $signout&&!$logout['authenticated']?' data-portal-logout':'' ?>><div class="card-body p-4">
<div class="text-center"><i class="bi bi-<?= $e($icon) ?> display-5 <?= $failed?'text-danger':'text-body-secondary' ?> d-block mb-3" aria-hidden="true"></i>
<h1 class="h4"<?= ($confirm||$failed||$signout||$signin||$passwordPage)?' tabindex="-1" autofocus':'' ?>><?= $e($heading) ?></h1>
<?php if($failed): ?>
<p class="text-break" role="alert"><?= $e($failure['message']) ?></p>
<p class="small text-body-secondary mb-0">Kehre zur Übersicht zurück. Für einen neuen Anmeldeversuch öffne den gewünschten Dienst erneut.</p>
</div>
<hr class="my-4">
<a class="btn btn-primary w-100" data-service-error-home href="<?= $e($assets) ?>index.php">Zur Übersicht</a>
<?php elseif($passwordPage): ?>
<p class="text-body-secondary mb-0"><?= $password['set']?'Lege dein Passwort für das Portalkonto fest.':'Fordere einen Link an, um dein Passwort neu festzulegen.' ?></p>
</div>
<?php if($password['error']!==null): ?><div data-initial-toast data-type="danger" role="alert" class="alert alert-danger mt-3"><?= $e($password['error']) ?></div><?php endif ?>
<?php if($password['notice']!==null): ?><div data-initial-toast data-type="success" role="status" class="alert alert-success mt-3"><?= $e($password['notice']) ?></div><?php endif ?>
<form method="post" action="<?= $e($assets) ?>password.php<?= $password['set']?'?set=1':'' ?>" class="mt-4" data-portal-password>
<input type="hidden" name="csrf" value="<?= $e($password['csrf']) ?>"><input type="hidden" name="action" value="<?= $password['set']?'set':'request' ?>">
<div class="vstack gap-3">
<?php if($password['set']): ?>
<p class="small text-body-secondary mb-0">Mindestens 12 Zeichen, höchstens 72 Bytes.</p>
<label class="form-label mb-0">Neues Passwort<input class="form-control" type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<label class="form-label mb-0">Passwort wiederholen<input class="form-control" type="password" name="password_repeat" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<?php else: ?>
<label class="form-label mb-0">E-Mail-Adresse<input class="form-control" type="email" name="email" value="<?= $e($password['email']) ?>" maxlength="254" autocomplete="email" required></label>
<?php endif ?>
</div>
<hr class="my-4">
<div class="row g-2"><div class="col-sm-6"><button class="btn btn-primary w-100" type="submit"><?= $password['set']?'Passwort speichern':'Link anfordern' ?></button></div>
<div class="col-sm-6"><a class="btn btn-secondary w-100" href="<?= $e($assets) ?>index.php">Zur Anmeldung</a></div></div>
</form>
<?php elseif($signin): ?>
<p class="text-body-secondary mb-0"><?= !empty($login['mfa'])?'Bestätige die Anmeldung mit deinem zweiten Faktor.':'Melde dich mit deinem Portalkonto an.' ?></p>
</div>
<?php if($login['error']!==null): ?><div data-initial-toast data-type="danger" role="alert" class="alert alert-danger mt-3"><?= $e($login['error']) ?></div><?php endif ?>
<?php if($login['notice']!==null): ?><div data-initial-toast data-type="<?= $login['warning']?'warning':'success' ?>" role="status" class="alert <?= $login['warning']?'alert-warning':'alert-success' ?> mt-3"><?= $e($login['notice']) ?></div><?php endif ?>
<?php if(!empty($login['mfa'])): ?>
<form method="post" action="<?= $e($assets) ?>index.php?mfa=1" class="mt-4"><input type="hidden" name="csrf" value="<?= $e($login['csrf']) ?>"><input type="hidden" name="action" value="mfa_verify"><label class="form-label w-100">Authenticator- oder Wiederherstellungscode<input class="form-control" name="code" autocomplete="one-time-code" maxlength="40" required autofocus></label><button class="btn btn-primary w-100 mt-2">Anmeldung bestätigen</button></form>
<form method="post" action="<?= $e($assets) ?>index.php?mfa=1" class="mt-3"><input type="hidden" name="csrf" value="<?= $e($login['csrf']) ?>"><button class="btn btn-outline-primary w-100" type="button" data-passkey>Passkey oder Sicherheitsschlüssel verwenden</button><p role="status" class="small mt-2 mb-0" data-passkey-status></p></form><script src="<?= $e($assets) ?>passkeys.js" defer></script>
<form method="post" action="<?= $e($assets) ?>index.php" class="mt-3"><input type="hidden" name="csrf" value="<?= $e($login['csrf']) ?>"><button class="btn btn-secondary w-100" name="action" value="mfa_cancel">Abbrechen</button></form>
<?php else: ?>
<form method="post" action="<?= $e($assets) ?>index.php" class="mt-4" data-portal-login>
<input type="hidden" name="csrf" value="<?= $e($login['csrf']) ?>">
<input type="hidden" name="return_to" id="login-return" value="<?= $e($login['return_to']) ?>">
<div class="vstack gap-3">
<label class="form-label mb-0">Benutzername oder E-Mail-Adresse<input class="form-control" name="username" value="<?= $e($login['username']) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" required></label>
<label class="form-label mb-0">Passwort<input class="form-control" type="password" name="password" autocomplete="current-password" maxlength="72" required></label>
<label class="form-check"><input class="form-check-input" type="checkbox" name="remember" value="1"<?= $login['remember']?' checked':'' ?>><span class="form-check-label">Angemeldet bleiben (30 Tage)</span></label>
</div>
<hr class="my-4">
<div class="row g-2"><div class="col-sm-6"><button class="btn btn-primary w-100" type="submit" name="action" value="login">Anmelden</button></div>
<div class="col-sm-6"><a class="btn btn-secondary w-100" href="<?= $e($assets) ?>password.php">Passwort vergessen?</a></div></div>
<button class="btn btn-outline-primary w-100 mt-3" type="button" data-passkey data-passkey-login><i class="bi bi-key-fill me-1" aria-hidden="true"></i>Mit Passkey anmelden</button><p class="small mt-2 mb-0" role="status" data-passkey-status></p>
<noscript><p class="small mt-2">Die Anmeldung mit Passkey benötigt JavaScript.</p></noscript>
</form><script src="<?= $e($assets) ?>passkeys.js?v=<?= (int)filemtime(__DIR__.'/../public/passkeys.js') ?>" defer></script>
<?php endif ?>
<?php elseif($signout&&!empty($logout['progress'])): $progress=$logout['progress']; ?>
<p class="text-body-secondary">Abmeldung bei <strong><?= $e($progress['service']['name']) ?></strong>.</p><p class="small mb-0"><?= $progress['auto']?'Die Abmeldung wird automatisch fortgesetzt.':'Die Abmeldung wurde noch nicht bestätigt. Du kannst sie erneut aufrufen oder diesen Dienst überspringen.' ?></p></div><hr class="my-4">
<?php if($progress['post']): ?><form method="post" action="<?= $e($progress['url']) ?>" data-slo-post data-slo-auto="<?= $progress['auto']?'1':'0' ?>"><input type="hidden" name="SAMLRequest" value="<?= $e($progress['xml']) ?>"><input type="hidden" name="RelayState" value="<?= $e($progress['relay']) ?>"><button class="btn btn-primary w-100">Beim Dienst abmelden</button></form>
<?php else: ?><a class="btn btn-primary w-100" href="<?= $e($progress['url']) ?>" data-slo-target data-slo-auto="<?= $progress['auto']?'1':'0' ?>">Beim Dienst abmelden</a><?php endif ?>
<form method="post" action="<?= $e($progress['return_url']) ?>" class="mt-3"><input type="hidden" name="csrf" value="<?= $e($logout['csrf']) ?>"><input type="hidden" name="action" value="saml_logout_skip"><input type="hidden" name="relay" value="<?= $e($progress['relay']) ?>"><button class="btn btn-outline-secondary w-100">Dienst überspringen</button></form><script src="<?= $e($assets) ?>saml-logout.js" defer></script>
<?php elseif($signout): ?>
<p class="text-break" role="status"><?= $logout['authenticated']?'Damit beendest du deine zentrale Portalanmeldung und die dauerhafte Anmeldung auf diesem Gerät.':'Deine zentrale Portalanmeldung auf diesem Gerät wurde beendet.' ?></p>
<p class="small text-body-secondary mb-0">Unsere Tools übernehmen die zentrale Abmeldung auf sichtbaren Seiten automatisch, gewöhnlich innerhalb von 30 Sekunden. Externe Dienste benötigen eine konfigurierte SAML-Abmeldung.</p>
<?php foreach($logout['results']??[] as $result): ?><p class="small <?= $result['ok']?'text-success':'text-warning-emphasis' ?>"><?= $e($result['name'].': '.$result['message']) ?></p><?php endforeach ?>
</div>
<hr class="my-4">
<?php if($logout['authenticated']): ?>
<form method="post" action="<?= $e($assets) ?>index.php" class="row g-2" data-portal-logout-confirm>
<input type="hidden" name="csrf" value="<?= $e($logout['csrf']) ?>">
<div class="col-sm-6"><button class="btn btn-primary w-100" type="submit" name="action" value="logout">Überall abmelden</button></div>
<div class="col-sm-6"><a class="btn btn-secondary w-100" href="<?= $e($assets) ?>index.php">Abbrechen</a></div>
</form>
<?php else: ?>
<a class="btn btn-primary w-100" data-login-again href="<?= $e($assets) ?>index.php?login=1">Erneut anmelden</a>
<?php endif ?>
<?php elseif($confirm): ?>
<p class="text-break">Mit der Anmeldung werden folgende Daten an <strong><?= $e($service) ?></strong> übermittelt:</p>
</div>
<?php if($consent['changed']): ?><p class="alert alert-warning" role="alert">Die Datenfelder haben sich inzwischen geändert. Bitte prüfe die aktualisierte Liste und bestätige erneut.</p><?php endif ?>
<table class="table portal-consent-data"><caption class="visually-hidden">Übermittelte Daten und Werte</caption><thead><tr><th scope="col">Datenfeld</th><th scope="col">Wert</th></tr></thead><tbody>
<?php $labels=['NameID'=>'Konto-ID','username'=>'Benutzername','name'=>'Anzeigename','first_name'=>'Vorname','last_name'=>'Nachname','email'=>'E-Mail-Adresse','urn:roles'=>'Dienstrollen'];
foreach(['NameID'=>[$consent['subject']]]+$consent['attributes'] as $field=>$values): ?>
<tr><th scope="row"><?= $e($labels[$field]??$field) ?></th><td><?php if(!$values): ?><span class="text-body-secondary">Keine</span><?php else: ?><ul class="list-unstyled mb-0"><?php foreach($values as $value): ?><li><?= $value!==''?$e((string)$value):'<span class="text-body-secondary">Nicht hinterlegt</span>' ?></li><?php endforeach ?></ul><?php endif ?></td></tr>
<?php endforeach ?>
<tr><th scope="row">Technischer Einmalcode</th><td class="small text-body-secondary">Kurzlebiger Code für die Portal-Anbindung. Wird erst nach der Bestätigung erzeugt; enthält kein Passwort.</td></tr>
</tbody></table>
<p class="small text-body-secondary mb-0">„Bestätigen &amp; merken“ merkt sich die Datenfelder für dein Konto und diesen Dienst. Ändert sich die Feldliste, fragen wir erneut. Änderungen einzelner Werte lösen keine neue Abfrage aus.</p>
<hr class="my-4">
<form method="post" action="<?= $e(withQuery('index.php',['saml_login'=>$consent['handle']])) ?>" class="row g-2" data-saml-consent>
<input type="hidden" name="action" value="saml_consent"><input type="hidden" name="csrf" value="<?= $e($consent['csrf']) ?>"><input type="hidden" name="saml_handle" value="<?= $e($consent['handle']) ?>">
<div class="col-md-4"><button class="btn btn-outline-primary w-100" type="submit" name="decision" value="once">Bestätigen</button></div>
<div class="col-md-4"><button class="btn btn-primary w-100" type="submit" name="decision" value="remember">Bestätigen &amp; merken</button></div>
<div class="col-md-4"><button class="btn btn-secondary w-100" type="submit" name="decision" value="cancel">Abbrechen</button></div>
</form>
<?php else: ?>
<p role="status" class="text-break"><?php if($launch): ?><strong><?= $e($service) ?></strong> wird für dich geöffnet.<?php else: ?>Deine Anmeldung im Produktionsportal war erfolgreich.<?= $service!==''?' Du wirst jetzt zu <strong>'.$e($service).'</strong> weitergeleitet.':'' ?><?php endif ?></p>
<p class="small text-body-secondary mb-0">Du wirst automatisch weitergeleitet. Falls das nicht funktioniert, wähle „Zum Dienst“.</p>
</div>
<hr class="my-4">
<div class="row g-2"><div class="col-sm-6">
<?php if($launch): ?><a id="portal-service-continue" data-portal-transfer class="btn btn-primary w-100" href="<?= $e($acs) ?>" rel="noreferrer">Zum Dienst</a><?php else: ?>
<form id="portal-saml-transfer" data-portal-transfer method="post" action="<?= $e($acs) ?>"><input type="hidden" name="SAMLResponse" value="<?= $e(base64_encode($xml)) ?>"><input type="hidden" name="RelayState" value="<?= $e($relay) ?>"><button type="submit" class="btn btn-primary w-100">Zum Dienst</button></form><?php endif ?>
</div><div class="col-sm-6"><a id="portal-transfer-cancel" class="btn btn-secondary w-100" href="<?= $e($assets) ?>index.php">Abbrechen</a></div></div>
<?php endif ?>
</div></section></main><?php require_once __DIR__.'/portal-updater/footer.php'; \PortalSuiteUi\footer('Produktionsportal','Wiwaltill/sso',null); ?><?php if(!$confirm&&!$failed&&!$signout&&!$signin&&!$passwordPage): ?><script src="<?= $e($assets) ?>service-transfer.js" defer></script><?php endif ?></body></html>
<?php return (string)ob_get_clean();
}
