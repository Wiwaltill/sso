<?php
declare(strict_types=1);
foreach(['local','settings','profile','email','connected-services','connected-api'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function reject(callable $fn):void{try{$fn();}catch(Throwable){return;}throw new RuntimeException('Invalid logout was accepted');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT,password TEXT,active INTEGER,admin INTEGER);INSERT INTO users VALUES(7,'fixture','hash',1,1)");
ProductionPortal\initializeConnectedServices($db);ProductionPortal\samlBoot();
$issuer='https://portal.example.org/index.php';$entity='https://wordpress.example.org/';$acs='https://wordpress.example.org/wp-login.php?saml_acs';$slo='https://wordpress.example.org/wp-login.php?saml_sls';
$keys=ProductionPortal\samlCredentials($db);$cert=preg_replace('/-----[^-]+-----|\s/','',$keys['certificate']);
$xml='<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" xmlns:ds="http://www.w3.org/2000/09/xmldsig#" entityID="'.$entity.'"><md:SPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"><md:KeyDescriptor><ds:KeyInfo><ds:X509Data><ds:X509Certificate>'.$cert.'</ds:X509Certificate></ds:X509Data></ds:KeyInfo></md:KeyDescriptor><md:SingleLogoutService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect" Location="'.$slo.'"/><md:AssertionConsumerService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="'.$acs.'"/></md:SPSSODescriptor></md:EntityDescriptor>';
$metadata=ProductionPortal\parseServiceMetadata($xml)[0];check($metadata['single_logout']['redirect']===$slo,'Metadata SLO endpoint missing');check(count($metadata['signing_certificates'])===1,'Dual-use certificate must be usable for signature verification');
ProductionPortal\saveConnectedService($db,['name'=>'External','description'=>'','url'=>$entity,'callback'=>$acs,'saml_entity_id'=>$entity,'external_saml'=>'1','icon'=>'cloud','saml_logout_metadata'=>json_encode($metadata)]);
$client=$db->query('SELECT id FROM portal_clients')->fetchColumn();$service=ProductionPortal\samlLogoutService($db,$client);check($service['endpoints']['redirect']===$slo,'Saved SLO endpoint missing');
$request=ProductionPortal\samlLogoutRequest($db,$issuer,$service,'7',['_session-one']);
check($request->getNameId()->getValue()==='7'&&$request->getSessionIndexes()===['_session-one'],'Logout must target the original subject and SAML session');
$request->setRelayState(str_repeat('a',64));$url=(new SAML2\HTTPRedirect())->getRedirectURL($request);parse_str(parse_url($url,PHP_URL_QUERY),$query);check(isset($query['Signature'],$query['SAMLRequest']),'Outbound logout must be signed');
$pending=['id'=>$request->getId(),'relay'=>str_repeat('a',64),'expires'=>time()+60,'service'=>$service];
$response=new SAML2\LogoutResponse();$sp=new SAML2\XML\saml\Issuer();$sp->setValue($entity);$response->setIssuer($sp);$response->setDestination(ProductionPortal\withQuery($issuer,['saml'=>'slo']));$response->setInResponseTo($request->getId());$response->setStatus(['Code'=>SAML2\Constants::STATUS_SUCCESS]);
check(ProductionPortal\samlValidateLogoutResponse($response,$pending,$pending['relay'],$issuer),'Correlated response rejected');
$response->setStatus(['Code'=>SAML2\Constants::STATUS_SUCCESS,'SubCode'=>SAML2\Constants::STATUS_PARTIAL_LOGOUT]);
check(!ProductionPortal\samlValidateLogoutResponse($response,$pending,$pending['relay'],$issuer),'Partial logout must not be reported as complete');
$response->setStatus(['Code'=>SAML2\Constants::STATUS_SUCCESS]);
reject(fn()=>ProductionPortal\samlValidateLogoutResponse($response,$pending,'wrong',$issuer));
reject(fn()=>ProductionPortal\samlValidateLogoutResponse($response,array_replace($pending,['expires'=>time()-1]),$pending['relay'],$issuer));
$response->setInResponseTo('_wrong-response');reject(fn()=>ProductionPortal\samlValidateLogoutResponse($response,$pending,$pending['relay'],$issuer));$response->setInResponseTo($request->getId());
ProductionPortal\samlSignLogoutMessage($db,$response);$document=$response->toSignedXML();$parsed=SAML2\Message::fromXML($document);
check(ProductionPortal\samlValidateLogoutResponse($parsed,$pending,$pending['relay'],$issuer),'Signed logout response rejected');
$_SERVER['REQUEST_METHOD']='POST';$_REQUEST=['SAMLResponse'=>base64_encode($document->ownerDocument->saveXML())];
check(ProductionPortal\samlReadLogoutMessage($issuer) instanceof SAML2\LogoutResponse,'Valid POST signature construction rejected');
$value=$document->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#','SignatureMethod')->item(0);$value->parentNode->removeChild($value);
$_REQUEST=['SAMLResponse'=>base64_encode($document->ownerDocument->saveXML())];
reject(fn()=>ProductionPortal\samlReadLogoutMessage($issuer));$_REQUEST=[];
$expired=ProductionPortal\samlLogoutRequest($db,$issuer,$service,'7',['_session-one']);$expired->setDestination(ProductionPortal\withQuery($issuer,['saml'=>'slo']));$expired->setNotOnOrAfter(time()-1);
$_REQUEST=['SAMLRequest'=>base64_encode($expired->toSignedXML()->ownerDocument->saveXML())];
reject(fn()=>ProductionPortal\samlReadLogoutMessage($issuer));$_REQUEST=[];
reject(fn()=>ProductionPortal\samlVerifyLogoutSignature(new SAML2\LogoutRequest(),$service,true));
$db->prepare('UPDATE portal_clients SET callback=? WHERE id=?')->execute(['https://other.example.org/acs',$client]);check(ProductionPortal\samlLogoutService($db,$client)===null,'Changed callback must not reuse stale logout metadata');
if(isset($argv[1])){
    require_once $argv[1];
    $settings=new OneLogin\Saml2\Settings(['strict'=>true,'sp'=>['entityId'=>$entity,'assertionConsumerService'=>['url'=>$acs],'singleLogoutService'=>['url'=>$slo]],'idp'=>['entityId'=>$issuer,'singleSignOnService'=>['url'=>ProductionPortal\withQuery($issuer,['saml'=>'sso'])],'x509cert'=>$keys['certificate']],'security'=>['wantMessagesSigned'=>true]]);
    $_GET=$query;$_SERVER=['HTTPS'=>'on','HTTP_HOST'=>'wordpress.example.org','SERVER_PORT'=>'443','REQUEST_URI'=>'/wp-login.php?saml_sls','SCRIPT_NAME'=>'/wp-login.php','REQUEST_METHOD'=>'GET'];
    $spRequest=new OneLogin\Saml2\LogoutRequest($settings,$query['SAMLRequest']);
    check($spRequest->isValid(),'Independent SP toolkit rejected the signed logout: '.($spRequest->getError()??''));
    check(OneLogin\Saml2\LogoutRequest::getNameId($spRequest->getXML())==='7','Independent SP changed the logout identity');
    $_GET=[];
}
echo "PASS SAML SLO metadata, dual-use certificates, signed requests, response correlation, expiry and unsigned-request rejection\n";
