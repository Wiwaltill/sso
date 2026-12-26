<?php
declare(strict_types=1);

foreach (['local','settings','profile','email','connected-services','connected-api'] as $file) require __DIR__.'/../src/'.$file.'.php';
use function ProductionPortal\{initializeConnectedServices,samlCredentials,samlConfiguration,samlRequest,samlResponse,samlRedeem};
function check(bool $ok, string $message): void { if(!$ok)throw new RuntimeException($message); }
function rejects(callable $fn): void { try{$fn();}catch(Throwable){return;}throw new RuntimeException('Invalid SAML operation accepted'); }
$directory=$argv[1]??''; $mode=$argv[2]??'issue';
if(!is_dir($directory))throw new RuntimeException('Provide a private temporary fixture directory.');
$db=new PDO('sqlite:'.$directory.'/idp.sqlite');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$issuer='https://portal.example.org/index.php';$callback='https://app.example.org/portal-login';$client=str_repeat('a',64);$hash=str_repeat('b',64);
if($mode==='init'){
    $db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY, username TEXT, password TEXT, active INTEGER, admin INTEGER)');
    $db->exec("INSERT INTO users VALUES (7,'sample','hash',1,1)");
    initializeConnectedServices($db);ProductionPortal\initializeProfiles($db);ProductionPortal\initializeEmail($db);
    $db->prepare('INSERT INTO portal_clients(id,secret_hash,name,description,url,callback,icon) VALUES(?,?,?,?,?,?,?)')->execute([$client,$hash,'App','','https://app.example.org/',$callback,'cloud']);
    $db->prepare('INSERT INTO portal_client_users VALUES (?,7)')->execute([$client]);
    $keys=samlCredentials($db);check(samlCredentials($db)===$keys,'Signing key changed between requests');
    file_put_contents($directory.'/metadata.json',json_encode(samlConfiguration($db,$issuer,'urn:production-portal:service:'.$client,$callback),JSON_THROW_ON_ERROR));
    echo "PASS IdP initialization, persistent key and existing account ID\n";exit;
}
$inputs=json_decode(file_get_contents($directory.'/requests.json'),true,512,JSON_THROW_ON_ERROR);
$responses=[];
$_SESSION=['portal_session'=>str_repeat('c',64)];
foreach($inputs as $input){
    $request=samlRequest($db,$issuer,$input);
    $xml=samlResponse($db,$issuer,$request,7);
    $responses[]=['state'=>$input['RelayState'],'xml'=>base64_encode($xml)];
    rejects(fn()=>samlResponse($db,$issuer,$request,7));
    // The limited API code never exposes a services ticket in browser XML.
    check(!str_contains($xml,'services_ticket'),'Backend service ticket entered browser response');
    $doc=new DOMDocument();$doc->loadXML($xml);$xp=new DOMXPath($doc);$xp->registerNamespace('a','urn:oasis:names:tc:SAML:2.0:assertion');
    $code=$xp->evaluate('string(//a:Attribute[@Name="portal_api_code"]/a:AttributeValue)');
    check(ProductionPortal\serviceCodeSession($db,$code,$client)===$_SESSION['portal_session'],'SAML API code lost its portal session binding');
    $index=$xp->evaluate('string(//a:AuthnStatement/@SessionIndex)');
    $participant=$db->prepare('SELECT portal_session FROM portal_saml_participants WHERE client_id=? AND user_id=7 AND session_index=?');$participant->execute([$client,$index]);
    check($participant->fetchColumn()===$_SESSION['portal_session'],'SAML participant was not recorded for central logout');$participant->closeCursor();
    check(samlRedeem($db,$client,'wrong',$code,'7')===null,'Wrong key redeemed code');
    check(samlRedeem($db,$client,$hash,$code,'8')===null,'Wrong subject redeemed code');
    check(samlRedeem($db,$client,$hash,$code,'7')==='7','API code did not preserve stable subject');
    check(samlRedeem($db,$client,$hash,$code,'7')===null,'API code reused');
    rejects(fn()=>samlResponse($db,$issuer,array_replace($request,['expires'=>time()-1]),7));
    rejects(fn()=>samlResponse($db,$issuer,array_replace($request,['id'=>'_'.bin2hex(random_bytes(24))]),8));
}
$last=samlRequest($db,$issuer,$inputs[0]);$last['id']='_'.bin2hex(random_bytes(24));
$db->prepare('DELETE FROM portal_client_users WHERE client_id=?')->execute([$client]);
rejects(fn()=>samlResponse($db,$issuer,$last,7));
$db->prepare('INSERT INTO portal_client_users VALUES (?,7)')->execute([$client]);
$db->exec('UPDATE users SET active=0 WHERE id=7');rejects(fn()=>samlResponse($db,$issuer,$last,7));
$db->exec('UPDATE users SET active=1 WHERE id=7');
rejects(fn()=>samlRequest($db,$issuer,['SAMLRequest'=>base64_encode(gzdeflate('<!DOCTYPE a><a/>'))]));
file_put_contents($directory.'/responses.json',json_encode($responses,JSON_THROW_ON_ERROR));
$before=$db->query('SELECT * FROM users')->fetchAll(PDO::FETCH_ASSOC);
$old=ProductionPortal\samlCredentials($db);ProductionPortal\samlRotate($db);
check(ProductionPortal\samlCredentials($db)['certificate']!==$old['certificate'],'Certificate rotation did not replace key');
check($db->query('SELECT * FROM users')->fetchAll(PDO::FETCH_ASSOC)===$before,'Certificate rotation changed accounts');
echo "PASS IdP assertions, request replay, grants, inactive accounts, code binding and one-time redemption\n";
