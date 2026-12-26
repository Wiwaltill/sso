<?php
declare(strict_types=1);
foreach(['local','settings','profile','email','connected-services','connected-api','team'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
use function ProductionPortal\{initializeConnectedServices,samlConsentFields,samlConsentRemembered,rememberSamlConsent,samlLoginData,samlResponse};
function consentCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function consentReject(callable $fn,int $code):void{try{$fn();}catch(DomainException $e){consentCheck($e->getCode()===$code,'Unexpected rejection');return;}throw new RuntimeException('Invalid consent context accepted');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT,password TEXT,active INTEGER,admin INTEGER,stromplaner INTEGER,"production-cloud" INTEGER)');
$db->exec("INSERT INTO users VALUES(1,'first','hash',1,1,0,0),(2,'second','hash',1,0,0,0)");
initializeConnectedServices($db);ProductionPortal\initializeProfiles($db);ProductionPortal\initializeEmail($db);
foreach(['a','b'] as $id){
 $db->prepare('INSERT INTO portal_clients(id,secret_hash,name,description,url,callback,icon) VALUES(?,?,?,?,?,?,?)')->execute([str_repeat($id,64),'hash','Example','','https://tool.example.org/','https://tool.example.org/acs','cloud']);
 $db->prepare('INSERT INTO portal_client_users VALUES(?,1),(?,2)')->execute([str_repeat($id,64),str_repeat($id,64)]);
}
$client=str_repeat('a',64);$other=str_repeat('b',64);
$request=['client'=>$client,'key_hash'=>'hash','acs'=>'https://tool.example.org/acs','entity'=>'urn:production-portal:service:'.$client,'id'=>'_'.str_repeat('c',32),'expires'=>time()+600];
$data=samlLoginData($db,$request,1);$fields=samlConsentFields($data);
consentCheck(!samlConsentRemembered($db,$client,1,$fields),'First login already remembered');
rememberSamlConsent($db,$client,1,$fields);
consentCheck(samlConsentRemembered($db,$client,1,$fields),'Remembered fields lost');
consentCheck(!samlConsentRemembered($db,$other,1,$fields)&&!samlConsentRemembered($db,$client,2,$fields),'Confirmation crossed user or service boundary');
$data['attributes']=array_reverse($data['attributes'],true);$data['attributes']['email']=['changed@example.org'];
consentCheck(samlConsentRemembered($db,$client,1,samlConsentFields($data)),'Value or order change required confirmation');
$data['attributes']['urn:roles']=[];
consentCheck(!samlConsentRemembered($db,$client,1,samlConsentFields($data)),'New empty roles field did not require confirmation');
rememberSamlConsent($db,$client,1,samlConsentFields($data));$data['attributes']['urn:roles']=['APP_ADMIN'];
consentCheck(samlConsentRemembered($db,$client,1,samlConsentFields($data)),'Role value change required confirmation');
unset($data['attributes']['urn:roles']);
consentCheck(!samlConsentRemembered($db,$client,1,samlConsentFields($data)),'Removed field did not require confirmation');
$stored=$db->query('SELECT fields FROM portal_saml_confirmations')->fetchColumn();
consentCheck(!str_contains($stored,'changed@example.org')&&!str_contains($stored,'APP_ADMIN'),'Private field values stored in confirmation');
consentReject(fn()=>samlLoginData($db,array_replace($request,['expires'=>time()-1]),1),400);
consentReject(fn()=>samlLoginData($db,array_replace($request,['acs'=>'https://other.example.org/acs']),1),403);
consentReject(fn()=>samlResponse($db,'https://portal.example.org/index.php',$request,1,['unexpected']),409);
ProductionPortal\samlInitialize($db);
consentCheck((int)$db->query('SELECT COUNT(*) FROM portal_saml_codes')->fetchColumn()===0,'Code issued before confirmation');
$db->exec('UPDATE users SET active=0 WHERE id=2');consentReject(fn()=>samlLoginData($db,$request,2),403);
$db->prepare('DELETE FROM portal_client_users WHERE client_id=? AND user_id=1')->execute([$client]);consentReject(fn()=>samlLoginData($db,$request,1),403);
ProductionPortal\changeConnectedServiceKey($db,$client,true);
consentCheck((int)$db->query('SELECT COUNT(*) FROM portal_saml_confirmations')->fetchColumn()===0,'Deleted service kept confirmations');
rememberSamlConsent($db,$other,2,$fields);ProductionPortal\deleteTeamAccount($db,2,1);
consentCheck((int)$db->query('SELECT COUNT(*) FROM portal_saml_confirmations')->fetchColumn()===0,'Deleted account kept confirmations');
require_once __DIR__.'/../src/saml-view.php';$_SERVER['SCRIPT_NAME']='/portal/index.php';
$html=ProductionPortal\portalTransferPage('',null,'','nonce',['company_name'=>'Example','theme'=>'dark'],false,'Tool <script>bad</script>',['consent'=>['attributes'=>['email'=>['person@example.org'],'urn:roles'=>['APP_ADMIN','APP_VIEWER']],'subject'=>'1','handle'=>str_repeat('d',64),'csrf'=>str_repeat('e',64),'changed'=>false]]);
consentCheck(str_contains($html,'Bestätigen &amp; merken')&&str_contains($html,'person@example.org')&&str_contains($html,'APP_VIEWER'),'Missing confirmation content');
consentCheck(!str_contains($html,'<script>bad</script>')&&!str_contains($html,'SAMLResponse')&&!str_contains($html,'requestSubmit')&&!str_contains($html,'setTimeout')&&!str_contains($html,'service-transfer.js'),'Confirmation auto-submitted or exposed transport');
echo "PASS field-set confirmation, value/order stability, user/service isolation, grant checks, code timing, lifecycle cleanup and escaped manual UI\n";
