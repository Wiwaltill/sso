<?php
declare(strict_types=1);
foreach(['local','settings','profile','email','connected-services','connected-api'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
require_once __DIR__.'/../src/saml-view.php';
$autoload=$argv[1]??'';
if(!is_file($autoload))throw new RuntimeException('Provide the test SP toolkit autoloader.');
require_once $autoload;
use function ProductionPortal\{initializeConnectedServices,saveConnectedService,samlRequest,samlResponse,samlCredentials,samlPostPage,samlPostPolicy};
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function rejects(callable $fn):void{try{$fn();}catch(Throwable){return;}throw new RuntimeException('Unregistered SAML target or missing grant accepted');}
function verifyRegisteredAcs(string $acs,string $entity):void
{
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT,password TEXT,active INTEGER,admin INTEGER); INSERT INTO users VALUES(7,'fixture','hash',1,1),(8,'without-grant','hash',1,0)");
initializeConnectedServices($db);ProductionPortal\initializeProfiles($db);ProductionPortal\initializeEmail($db);
$issuer='https://portal.example.org/index.php';
saveConnectedService($db,['name'=>'WordPress fixture','description'=>'','url'=>'https://wordpress.example.org/site/','callback'=>$acs,'saml_entity_id'=>$entity,'external_saml'=>'1','icon'=>'cloud','initial_access_present'=>'1','initial_users'=>['7']]);
$id=$db->query('SELECT id FROM portal_clients')->fetchColumn();
$escape=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
$makeRequest=static function(string $target)use($issuer,$entity,$escape):array{
    $xml='<samlp:AuthnRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_'.bin2hex(random_bytes(24)).'" Version="2.0" IssueInstant="'.gmdate('Y-m-d\TH:i:s\Z').'" Destination="'.$escape(ProductionPortal\withQuery($issuer,['saml'=>'sso'])).'" AssertionConsumerServiceURL="'.$escape($target).'" ProtocolBinding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"><saml:Issuer>'.$escape($entity).'</saml:Issuer><samlp:NameIDPolicy Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent" AllowCreate="true"/></samlp:AuthnRequest>';
    return ['SAMLRequest'=>base64_encode(gzdeflate($xml)),'RelayState'=>'fixture-relay'];
};
$request=samlRequest($db,$issuer,$makeRequest($acs));
check($request['acs']===$acs,'SAML request lost the WordPress ACS flag');
foreach([$acs.'&extra=other',$acs.'=1',str_replace('/site/','/other/',$acs),'https://other.example.org/acs?handler=saml&tenant=example',str_replace('tenant=example','tenant=other',$acs),str_replace('handler=saml&tenant=example','tenant=example&handler=saml',$acs),explode('?',$acs,2)[0]] as $target)if($target!==$acs)rejects(fn()=>samlRequest($db,$issuer,$makeRequest($target)));
rejects(fn()=>samlResponse($db,$issuer,$request,8));
$response=samlResponse($db,$issuer,$request,7);
$doc=new DOMDocument();$doc->loadXML($response);$xp=new DOMXPath($doc);$xp->registerNamespace('a','urn:oasis:names:tc:SAML:2.0:assertion');
check($doc->documentElement->getAttribute('Destination')===$acs&&$xp->evaluate('string(//a:SubjectConfirmationData/@Recipient)')===$acs,'Signed response changed destination or recipient query');
$settings=new OneLogin\Saml2\Settings(['strict'=>true,'debug'=>false,'sp'=>['entityId'=>$entity,'assertionConsumerService'=>['url'=>$acs,'binding'=>'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST']],'idp'=>['entityId'=>$issuer,'singleSignOnService'=>['url'=>ProductionPortal\withQuery($issuer,['saml'=>'sso'])],'x509cert'=>samlCredentials($db)['certificate']],'security'=>['wantMessagesSigned'=>true,'wantAssertionsSigned'=>true,'wantAssertionsEncrypted'=>false,'requestedAuthnContext'=>false]]);
$_SERVER['HTTPS']='on';$_SERVER['HTTP_HOST']=parse_url($acs,PHP_URL_HOST);$_SERVER['SERVER_PORT']='443';$_SERVER['SCRIPT_NAME']=parse_url($acs,PHP_URL_PATH);$_SERVER['REQUEST_URI']=parse_url($acs,PHP_URL_PATH).'?'.parse_url($acs,PHP_URL_QUERY);$_SERVER['REQUEST_METHOD']='POST';parse_str(parse_url($acs,PHP_URL_QUERY),$_GET);
$sp=new OneLogin\Saml2\Response($settings,base64_encode($response));
check($sp->isValid($request['id']),'SP toolkit rejected the signed WordPress response: '.($sp->getError()??''));
check($sp->getNameId()==='7','WordPress response changed the persistent portal identity');
check(!array_key_exists('urn:roles',$sp->getAttributes()),'Unmanaged service emitted roles');
ProductionPortal\saveConnectedService($db,['client_id'=>$id,'name'=>'Role fixture','description'=>'','url'=>'https://service.example.org/','callback'=>$acs,'saml_entity_id'=>$entity,'external_saml'=>'1','icon'=>'cloud','role_catalog_present'=>'1','service_roles_enabled'=>'1','service_role_catalog'=>"APP_ADMIN | Verwaltung\nAPP_VIEWER | Lesen"]);
ProductionPortal\saveConnectedServiceAccess($db,['client_id'=>$id,'users'=>['7'],'role_assignments_present'=>'1','service_roles'=>['7'=>['APP_ADMIN','APP_VIEWER']]]);
foreach([['APP_ADMIN','APP_VIEWER'],[]] as $expectedRoles){
    if(!$expectedRoles)ProductionPortal\saveConnectedServiceAccess($db,['client_id'=>$id,'users'=>['7'],'role_assignments_present'=>'1']);
    $roleRequest=samlRequest($db,$issuer,$makeRequest($acs));
    $roleResponse=samlResponse($db,$issuer,$roleRequest,7);
    $roleSp=new OneLogin\Saml2\Response($settings,base64_encode($roleResponse));
    check($roleSp->isValid($roleRequest['id']),'Role assertion signature/recipient validation failed: '.($roleSp->getError()??''));
    check(array_key_exists('urn:roles',$roleSp->getAttributes())&&$roleSp->getAttributes()['urn:roles']===$expectedRoles,'Multi-value or empty role attribute failed toolkit parsing');
    check($roleSp->getNameId()==='7','Role assignment changed stable identity');
}

$html=samlPostPage($acs,$response,'fixture-relay','fixture-nonce',ProductionPortal\defaultDesign(),false,'WordPress');
check(str_contains($html,'action="'.$escape($acs).'"')&&str_contains($html,'method="post"'),'Handoff page lost the exact registered ACS');
check(str_contains(samlPostPolicy($acs,'fixture-nonce'),'form-action '.explode('?',$acs,2)[0])&&!str_contains(samlPostPolicy($acs,'fixture-nonce'),'?'),'CSP contains an unsupported query source');
$db->prepare('DELETE FROM portal_client_users WHERE client_id=?')->execute([$id]);
rejects(fn()=>samlResponse($db,$issuer,samlRequest($db,$issuer,$makeRequest($acs)),7));
}
verifyRegisteredAcs('https://wordpress.example.org/site/wp-login.php?saml_acs','https://wordpress.example.org/site/wp-login.php?saml_metadata');
verifyRegisteredAcs('https://service.example.org/site/acs?handler=saml&tenant=example','urn:example:external-service');
echo "PASS generic and WordPress HTTPS ACS queries, exact request target, signed POST responses verified by SP toolkit, persistent identity, CSP and grant revocation\n";
