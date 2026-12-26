<?php
declare(strict_types=1);
require_once __DIR__.'/saml-view.php';
header('Content-Type: text/html; charset=utf-8');
echo ProductionPortal\portalLoginPage($styleNonce,$design,$hasLogo,[
    'mfa'=>true,'csrf'=>$_SESSION['csrf'],'error'=>$error,'notice'=>null,'warning'=>false,
    'return_to'=>'index.php?mfa=1','username'=>'','remember'=>false
]);
