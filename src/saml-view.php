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

function portalTransferPage(string $acs,?string $xml,string $relay,string $nonce,array $design,bool $hasLogo,string $service): string
{
    $launch=$xml===null;
    $heading=$launch?'Dienst wird geöffnet':'Anmeldung wird fortgesetzt';
    $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $assets=rtrim(dirname($_SERVER['SCRIPT_NAME']??'/index.php'),'/').'/';
    $primary=preg_match('/\A#[a-f0-9]{6}\z/i',$design['primary_color']??'')?$design['primary_color']:'#0d6efd';
    $header=preg_match('/\A#[a-f0-9]{6}\z/i',$design['header_color']??'')?$design['header_color']:'#0d6efd';
    $theme=in_array($design['theme']??'', ['system','light','dark'],true)?$design['theme']:'system';
    $company=$design['company_name']??'';
    ob_start(); ?>
<!doctype html><html lang="de" data-default-theme="<?= $theme ?>" data-bs-theme="<?= $theme==='dark'?'dark':'light' ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= $launch?'Dienst öffnen':'Anmeldung fortsetzen' ?> · Produktionsportal<?= $company!==''?' · '.$e($company):'' ?></title>
<link rel="icon" href="<?= $e($assets) ?>assets/portal-tab.png"><link rel="stylesheet" href="<?= $e($assets) ?>assets/bootstrap/bootstrap.min.css"><link rel="stylesheet" href="<?= $e($assets) ?>portal.css">
<script src="<?= $e($assets) ?>theme.js"></script>
<style nonce="<?= $e($nonce) ?>">:root{--portal-primary:<?= $primary ?>;--portal-primary-rgb:<?= implode(', ',array_map('hexdec',str_split(substr($primary,1),2))) ?>;--portal-primary-ink:<?= brandInk($primary) ?>;--portal-header:<?= $header ?>;--portal-header-ink:<?= brandInk($header) ?>}</style>
</head><body class="d-flex flex-column min-vh-100"><header class="portal-navbar shadow-sm py-3"><div class="container d-flex align-items-center gap-2 text-break">
<?php if($hasLogo): ?><img class="portal-logo" src="<?= $e($assets) ?>brand-logo.php" alt=""><?php endif ?><strong class="navbar-brand text-wrap"><?= $e($company!==''?$company.' · Produktionsportal':'Produktionsportal') ?></strong></div></header>
<main class="container py-5 flex-grow-1"><section class="card shadow-sm mx-auto portal-login"><div class="card-body p-4">
<h1 class="h4"><?= $heading ?></h1><p role="status"><?php if($launch): ?><strong><?= $e($service) ?></strong> wird für dich geöffnet.<?php else: ?>Du wirst<?= $service!==''?' bei <strong>'.$e($service).'</strong>':'' ?> angemeldet.<?php endif ?></p>
<?php if($launch): ?><a id="portal-service-continue" class="btn btn-primary" href="<?= $e($acs) ?>" rel="noreferrer">Weiter</a><?php else: ?>
<form id="portal-saml-transfer" method="post" action="<?= $e($acs) ?>"><input type="hidden" name="SAMLResponse" value="<?= $e(base64_encode($xml)) ?>"><input type="hidden" name="RelayState" value="<?= $e($relay) ?>"><button type="submit" class="btn btn-primary">Weiter</button></form><?php endif ?>
<p class="small text-body-secondary mt-3 mb-0">Falls die automatische Weiterleitung nicht startet, wähle „Weiter“.</p>
</div></section></main><?php require_once __DIR__.'/portal-updater/footer.php'; \PortalSuiteUi\footer('Produktionsportal','Wiwaltill/sso',null); ?><script nonce="<?= $e($nonce) ?>"><?php if($launch): ?>setTimeout(()=>location.replace(document.getElementById('portal-service-continue').href),900)<?php else: ?>document.getElementById('portal-saml-transfer').requestSubmit()<?php endif ?></script></body></html>
<?php return (string)ob_get_clean();
}
