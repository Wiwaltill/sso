<?php
declare(strict_types=1);
if(!defined('PAIRING_TEST_ROOT')){http_response_code(404);exit;}
require_once PAIRING_TEST_ROOT.'/src/portal-pairing/Wizard.php';
foreach(['local','settings','profile','email','connected-services'] as $name)require_once PAIRING_TEST_ROOT.'/src/'.$name.'.php';
session_name('fixture_tool');session_start();$_SESSION['csrf']??=str_repeat('d',64);
$file=PAIRING_TEST_ROOT.'/fixture-tool.json';$current=is_file($file)?json_decode(file_get_contents($file),true):null;
PortalSuitePairing\Wizard::handle([
 'admin'=>true,'actor'=>'fixture-admin','csrf'=>$_SESSION['csrf'],'csrf_name'=>'csrf',
 'application'=>'power-planner','name'=>'Stromplaner','start'=>'https://tool.example.org/sub/','callback'=>'https://tool.example.org/sub/portal-login',
 'return'=>'/tool/settings#sso','return_absolute'=>'https://tool.example.org/sub/settings','team'=>'/tool/team','script'=>'/portal-pairing.js','current'=>$current,
 'request'=>static function(string $url,?array $input=null):array{
    if($input===null)return ['version'=>1,'issuer'=>'https://portal.example.org/index.php','pairing_supported'=>true];
    $db=ProductionPortal\portalDb(PAIRING_TEST_ROOT);ProductionPortal\initializeConnectedServices($db);
    return ProductionPortal\redeemServicePairing($db,$input['code'],$input['verifier'],'https://portal.example.org/index.php')??[];
 },
 'save'=>static function(array $config)use($file):void{file_put_contents($file,json_encode($config,JSON_THROW_ON_ERROR));}
]);
header("Content-Security-Policy: default-src 'self'; script-src 'self'; form-action 'self'; base-uri 'none'");
?><!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/assets/bootstrap/bootstrap.min.css"><body><main class="container"><section class="card card-body"><h1>Tool-Einstellungen</h1><?php PortalSuitePairing\Wizard::render(); ?><form><label>Andere Eingaben<input name="unrelated" class="form-control"></label><input name="file" type="file"><input name="client_id"><input name="portal_url"><input name="portal_key" type="password" required></form></section></main></body></html>
