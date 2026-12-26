<?php
declare(strict_types=1);
foreach(['local','settings','profile','email','connected-services','auth'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
use function ProductionPortal\{pairingRequest,approveServicePairing,redeemServicePairing,authenticatedPairingClient,initializeConnectedServices,saveConnectedService,changeConnectedServiceKey,parseServiceMetadata};
use PortalSuitePairing\Http;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejects(callable $fn):void{try{$fn();}catch(Throwable){return;}throw new RuntimeException('Invalid setup accepted');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT,active INTEGER,admin INTEGER); INSERT INTO users VALUES(1,'admin',1,1),(2,'member',1,0)");
initializeConnectedServices($db);initializeConnectedServices($db);
$key=str_repeat('a',64);$verifier=str_repeat('b',64);$state=str_repeat('c',64);$issuer='https://portal.example.org/index.php';
$request=['application'=>'power-planner','url'=>'https://tool.example.org/sub/','callback'=>'https://tool.example.org/sub/portal-login','return_uri'=>'https://tool.example.org/sub/settings','state'=>$state,'challenge'=>hash('sha256',$verifier),'key_hash'=>hash('sha256',$key)];
check(Http::issuer('https://portal.example.org/',$issuer)===$issuer,'Portal root address did not normalize safely');
rejects(fn()=>Http::issuer('https://portal.example.org/','https://other.example.org/index.php'));
$p=pairingRequest($request);check($p['name']==='Stromplaner','Tool name was not preserved');
check(pairingRequest(array_replace($request,['application'=>'future-tool','name'=>'Future Tool']))['name']==='Future Tool','Future compatible tools require a portal code change');
rejects(fn()=>ProductionPortal\pairingToolPath('future-tool','settings?next=https://other.example.org'));
rejects(fn()=>pairingRequest(array_replace($request,['return_uri'=>'https://other.example.org/settings'])));
rejects(fn()=>pairingRequest(array_replace($request,['callback'=>'https://tool.example.org/other/portal-login'])));
rejects(fn()=>pairingRequest(array_replace($request,['return_uri'=>'https://tool.example.org/sub/settings?next=https://other.example.org'])));
rejects(fn()=>pairingRequest(array_replace($request,['state'=>['invalid']])));
$before=$db->query('SELECT * FROM users')->fetchAll(PDO::FETCH_ASSOC);
$target=approveServicePairing($db,$p,['1']);parse_str(parse_url($target,PHP_URL_QUERY),$query);$code=$query['portal_pair_code'];
check($query['portal_pair_state']===$state&&!str_contains($target,$key)&&!str_contains($target,$verifier),'Secret escaped into a URL');
$id=$db->query('SELECT id FROM portal_clients')->fetchColumn();
check(authenticatedPairingClient($db,$id,$key)===null,'Pending approval key became usable before exchange');
check(redeemServicePairing($db,$code,str_repeat('f',64),$issuer)===null,'Wrong verifier accepted');
$reply=redeemServicePairing($db,$code,$verifier,$issuer);
check($reply['client_id']===$id&&$reply['issuer']===$issuer&&$reply['redirect_uri']===$p['callback'],'Setup response changed identity');
check(redeemServicePairing($db,$code,$verifier,$issuer)===null,'One-time setup code reused');
check(authenticatedPairingClient($db,$id,$key)!==null,'Approved tool key not accepted');
$original=changeConnectedServiceKey($db,$id,false);$primary=$original['secret'];
check(authenticatedPairingClient($db,$id,$key)===null,'Rotation did not revoke additional keys');
$target=approveServicePairing($db,$p,['2']);parse_str(parse_url($target,PHP_URL_QUERY),$q);$reply=redeemServicePairing($db,$q['portal_pair_code'],$verifier,$issuer);
check($reply['client_id']===$id&&(int)$db->query('SELECT COUNT(*) FROM portal_clients')->fetchColumn()===1,'Repeated setup duplicated service');
check(authenticatedPairingClient($db,$id,$key)!==null&&authenticatedPairingClient($db,$id,$primary)!==null,'Guided setup invalidated existing manual key');
check($db->query('SELECT user_id FROM portal_client_users')->fetchAll(PDO::FETCH_COLUMN)===[1],'Repeated setup rewrote grants');
check($db->query('SELECT * FROM users')->fetchAll(PDO::FETCH_ASSOC)===$before,'Setup changed portal accounts');
$target=approveServicePairing($db,$p,[]);parse_str(parse_url($target,PHP_URL_QUERY),$q);$db->exec('UPDATE portal_pair_codes SET expires=0');
check(redeemServicePairing($db,$q['portal_pair_code'],$verifier,$issuer)===null,'Expired setup accepted');
check(ProductionPortal\loginReturnTarget('index.php?page=pairing&handle='.$state)==='index.php?page=pairing&handle='.$state,'Login lost pending setup');
foreach(['http://tool.example.org/','https://user:secret@tool.example.org/','https://tool.example.org:8443/','https://tool.example.org/#fragment',"https://tool.example.org/\r\nX-Test:yes"] as $url)rejects(fn()=>Http::url($url));
foreach(['127.0.0.1','10.0.0.1','169.254.169.254','::1','::ffff:127.0.0.1'] as $ip)rejects(fn()=>Http::addresses([['ip'=>$ip]]));
check(Http::addresses([['ip'=>'8.8.8.8']])===['8.8.8.8'],'Public resolution rejected');
$xml='<EntityDescriptor xmlns="urn:oasis:names:tc:SAML:2.0:metadata" entityID="urn:example:service"><SPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"><AssertionConsumerService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="https://external.example.org/acs" index="0"/><AssertionConsumerService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="https://external.example.org/other-acs" index="1"/></SPSSODescriptor></EntityDescriptor>';
$choices=parseServiceMetadata($xml);check(count($choices)===2&&$choices[0]['entity']==='urn:example:service','Metadata endpoints not imported');
rejects(fn()=>parseServiceMetadata('<!DOCTYPE a [<!ENTITY x SYSTEM "https://external.example.org/entity">]>'.$xml));
rejects(fn()=>parseServiceMetadata(str_replace('HTTP-POST','HTTP-Artifact',$xml)));
rejects(fn()=>parseServiceMetadata(str_replace('https://external.example.org/','http://external.example.org/',$xml)));
rejects(fn()=>parseServiceMetadata('<invalid/>'));
rejects(fn()=>parseServiceMetadata(str_replace('<EntityDescriptor ','<EntityDescriptor validUntil="2000-01-01T00:00:00Z" ',$xml)));
$legacySnapshot=static function()use($db,$id):array{
    $s=$db->prepare('SELECT * FROM portal_clients WHERE id=?');$s->execute([$id]);$client=$s->fetch(PDO::FETCH_ASSOC);
    $s=$db->prepare('SELECT * FROM portal_client_users WHERE client_id=? ORDER BY user_id');$s->execute([$id]);return [$client,$s->fetchAll(PDO::FETCH_ASSOC)];
};
$legacyBefore=$legacySnapshot();
$wordpress='https://wordpress.example.org/site/wp-login.php?saml_acs';
$wpXml=str_replace(['urn:example:service','https://external.example.org/acs','https://external.example.org/other-acs'],['https://wordpress.example.org/site/wp-login.php?saml_metadata',$wordpress,$wordpress],$xml);
$import=parseServiceMetadata($wpXml);check(count($import)===1&&$import[0]['callback']===$wordpress,'WordPress metadata lost its exact query or subpath');
$external=['name'=>'WordPress fixture','description'=>'','url'=>'https://wordpress.example.org/site/','callback'=>$wordpress,'saml_entity_id'=>$import[0]['entity'],'external_saml'=>'1','icon'=>'cloud','initial_access_present'=>'1','initial_users'=>['2']];
check(saveConnectedService($db,$external)===null,'Pure WordPress SAML unexpectedly issued API credentials');
$wp=$db->query("SELECT * FROM portal_clients WHERE name='WordPress fixture'")->fetch(PDO::FETCH_ASSOC);
$edit=$external;unset($edit['initial_access_present'],$edit['initial_users']);$edit['client_id']=$wp['id'];$edit['description']='Updated description';
saveConnectedService($db,$edit);
$after=$db->prepare('SELECT * FROM portal_clients WHERE id=?');$after->execute([$wp['id']]);$after=$after->fetch(PDO::FETCH_ASSOC);
check($after['id']===$wp['id']&&$after['secret_hash']===$wp['secret_hash']&&$after['callback']===$wordpress&&$after['api_enabled']===0,'Editing WordPress changed coupling identity, key or ACS');
$grants=$db->prepare('SELECT user_id FROM portal_client_users WHERE client_id=?');$grants->execute([$wp['id']]);check($grants->fetchAll(PDO::FETCH_COLUMN)===[2],'Editing WordPress changed personal grants');
$legacy=$external;unset($legacy['external_saml']);rejects(fn()=>saveConnectedService($db,$legacy));
foreach(['https://service.example.org/acs?handler=saml&tenant=example','https://service.example.org:8443/sub/callback?token_name=&mode=login','https://service.example.org/receive?%73aml_acs','https://service.example.org/receive?flag'] as $general){
    $generalXml=str_replace($wordpress,htmlspecialchars($general,ENT_QUOTES|ENT_XML1,'UTF-8'),$wpXml);
    check(parseServiceMetadata($generalXml)[0]['callback']===$general,'Metadata import restricted or normalized a generic HTTPS ACS');
    check(ProductionPortal\httpsServiceCallback(['callback'=>$general,'external_saml'=>'1'],'https://service.example.org/')===$general,'Manual SAML setup changed fixed query parameters');
    rejects(fn()=>ProductionPortal\httpsServiceCallback(['callback'=>$general],'https://service.example.org/'));
}
foreach(['http://service.example.org/acs?handler=saml','https://user:password@service.example.org/acs?handler=saml','https://service.example.org/acs?handler=saml#fragment',"https://service.example.org/acs?handler=saml\r\nX-Test:yes"] as $bad){
    rejects(fn()=>ProductionPortal\httpsServiceCallback(['callback'=>$bad,'external_saml'=>'1'],'https://service.example.org/'));
    rejects(fn()=>parseServiceMetadata(str_replace($wordpress,htmlspecialchars($bad,ENT_QUOTES|ENT_XML1,'UTF-8'),$wpXml)));
}
saveConnectedService($db,['name'=>'External','description'=>'','url'=>'https://external.example.org/','callback'=>$choices[0]['callback'],'saml_entity_id'=>$choices[0]['entity'],'external_saml'=>'1','icon'=>'cloud']);
check((int)$db->query("SELECT api_enabled FROM portal_clients WHERE saml_entity_id='urn:example:service'")->fetchColumn()===0,'External SAML unexpectedly enabled API');
check($legacySnapshot()===$legacyBefore,'External SAML configuration changed an existing coupling, key or grant');
saveConnectedService($db,['client_id'=>$id,'name'=>'Existing tool','description'=>'','url'=>'https://tool.example.org/sub/','callback'=>'https://tool.example.org/sub/new-acs','icon'=>'cloud']);
check(authenticatedPairingClient($db,$id,$key)===null&&authenticatedPairingClient($db,$id,$primary)!==null,'Callback change did not revoke additional credentials safely');
changeConnectedServiceKey($db,$id,true);check(authenticatedPairingClient($db,$id,$key)===null,'Deleted service kept an API key');
echo "PASS setup proof, one-time and expiry, old key and grants preserved, rotation/deletion, URL/DNS protection, metadata preview and external SAML-only mode\n";
