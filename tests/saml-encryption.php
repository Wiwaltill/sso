<?php
declare(strict_types=1);
foreach(['local','settings','profile','email','connected-services','connected-api'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
require_once $argv[1];
use function ProductionPortal\{initializeConnectedServices,saveConnectedService,saveConnectedServiceAccess,samlRequest,samlResponse,samlCredentials,parseServiceMetadata,samlEncryptionSettings,spEncryptionCertificate};
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function reject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Invalid certificate accepted');}
function certificate(int $bits=2048,int $days=365):array{
 $opts=['config'=>__DIR__.'/../src/saml/openssl.cnf','digest_alg'=>'sha256','private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>$bits];
 $key=openssl_pkey_new($opts);$csr=openssl_csr_new(['commonName'=>'Example SP fixture'],$key,$opts);$cert=openssl_csr_sign($csr,null,$key,$days,$opts);openssl_pkey_export($key,$private,null,$opts);openssl_x509_export($cert,$public);return [$private,$public];
}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT,password TEXT,active INTEGER,admin INTEGER); INSERT INTO users VALUES(7,'fixture-user','hash',1,1)");
initializeConnectedServices($db);ProductionPortal\initializeProfiles($db);ProductionPortal\initializeEmail($db);
$issuer='https://portal.example.org/index.php';$acs='https://service.example.org/wp-login.php?saml_acs';$entity='urn:example:encrypted-service';
$fields=['name'=>'Encrypted fixture','description'=>'','url'=>'https://service.example.org/','callback'=>$acs,'saml_entity_id'=>$entity,'external_saml'=>'1','icon'=>'cloud','initial_access_present'=>'1','initial_users'=>['7']];
saveConnectedService($db,$fields);$id=$db->query('SELECT id FROM portal_clients')->fetchColumn();$fields['client_id']=$id;
$before=$db->query('SELECT * FROM portal_clients')->fetchAll(PDO::FETCH_ASSOC);
[$private,$public]=certificate();[$otherPrivate,$otherPublic]=certificate();
$makeRequest=static function()use($db,$issuer,$acs,$entity):array{
 $e=static fn($s)=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
 $xml='<samlp:AuthnRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_'.bin2hex(random_bytes(24)).'" Version="2.0" IssueInstant="'.gmdate('Y-m-d\TH:i:s\Z').'" Destination="'.$e(ProductionPortal\withQuery($issuer,['saml'=>'sso'])).'" AssertionConsumerServiceURL="'.$e($acs).'" ProtocolBinding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"><saml:Issuer>'.$entity.'</saml:Issuer></samlp:AuthnRequest>';
 return samlRequest($db,$issuer,['SAMLRequest'=>base64_encode(gzdeflate($xml))]);
};
$_SERVER+=['HTTPS'=>'on','HTTP_HOST'=>'service.example.org','SERVER_PORT'=>'443','SCRIPT_NAME'=>'/wp-login.php','REQUEST_URI'=>'/wp-login.php?saml_acs','REQUEST_METHOD'=>'POST'];$_GET=['saml_acs'=>''];
$settings=static function(string $key,bool $encrypted=true)use($issuer,$acs,$entity,$db,$public):OneLogin\Saml2\Settings{
 return new OneLogin\Saml2\Settings(['strict'=>true,'debug'=>false,'sp'=>['entityId'=>$entity,'assertionConsumerService'=>['url'=>$acs],'privateKey'=>$key,'x509cert'=>$public],'idp'=>['entityId'=>$issuer,'singleSignOnService'=>['url'=>ProductionPortal\withQuery($issuer,['saml'=>'sso'])],'x509cert'=>samlCredentials($db)['certificate']],'security'=>['wantMessagesSigned'=>true,'wantAssertionsSigned'=>true,'wantAssertionsEncrypted'=>$encrypted,'requestedAuthnContext'=>false]]);
};
$request=$makeRequest();$plain=samlResponse($db,$issuer,$request,7);
$sp=new OneLogin\Saml2\Response($settings($private),base64_encode($plain));check(!$sp->isValid($request['id']),'SP requiring encrypted assertions accepted plaintext');
$config=['saml_encryption_present'=>'1','saml_encrypt'=>'1','saml_sp_certificate'=>$public];
foreach(['',$private,$public.$private,$public.$public,certificate(1024)[1],certificate(2048,0)[1],'not a certificate'] as $bad)reject(fn()=>saveConnectedService($db,$fields+array_replace($config,['saml_sp_certificate'=>$bad])));
check($db->query('SELECT * FROM portal_clients')->fetchAll(PDO::FETCH_ASSOC)===$before,'Failed encryption configuration changed existing service');
saveConnectedService($db,$fields+$config);
ProductionPortal\saveServiceRoleCatalog($db,$id,['role_catalog_present'=>'1','service_roles_enabled'=>'1','service_role_catalog'=>'APP_ADMIN | Verwaltung']);
saveConnectedServiceAccess($db,['client_id'=>$id,'users'=>['7'],'role_assignments_present'=>'1','service_roles'=>['7'=>['APP_ADMIN']]]);
$diagnosticTables=['users','portal_clients','portal_client_users','portal_client_roles','portal_client_encryption','portal_saml_requests','portal_saml_codes','portal_saml_key'];
$snapshot=static function()use($db,$diagnosticTables):array{ $rows=[];foreach($diagnosticTables as $table)$rows[$table]=$db->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);return $rows; };
$diagnosticBefore=$snapshot();$diagnostic=ProductionPortal\testSamlEncryption($db,$id);
check($snapshot()===$diagnosticBefore,'Diagnostic changed accounts, grants, settings, keys or live SAML codes/requests');
check(count($diagnostic['checks'])===4&&$diagnostic['fingerprint']===openssl_x509_fingerprint($public,'sha256'),'Diagnostic did not verify saved encryption configuration');
check(array_keys($diagnostic)===['checks','fingerprint','scope']&&!str_contains(json_encode($diagnostic),'fixture-user')&&!str_contains(json_encode($diagnostic),'PRIVATE KEY')&&!str_contains(json_encode($diagnostic),'EncryptedData'),'Diagnostic disclosed identity, keys or assertion XML');
reject(fn()=>ProductionPortal\testSamlEncryption($db,'invalid'));
foreach([1,2] as $attempt){
 $request=$makeRequest();$xml=samlResponse($db,$issuer,$request,7);$doc=new DOMDocument();$doc->loadXML($xml);$xp=new DOMXPath($doc);$xp->registerNamespace('a','urn:oasis:names:tc:SAML:2.0:assertion');$xp->registerNamespace('e','http://www.w3.org/2001/04/xmlenc#');
 check($xp->query('//a:EncryptedAssertion')->length===1&&$xp->query('//a:Assertion')->length===0&&!str_contains($xml,'fixture-user')&&!str_contains($xml,'APP_ADMIN'),'Assertion or identity remained in plaintext');
 check($xp->evaluate('string(//e:EncryptedData/e:EncryptionMethod/@Algorithm)')==='http://www.w3.org/2009/xmlenc11#aes256-gcm','Unexpected data encryption algorithm');
 $sp=new OneLogin\Saml2\Response($settings($private),base64_encode($xml));check($sp->isValid($request['id']),'SP rejected signed/encrypted response: '.($sp->getError()??''));
 check($sp->getNameId()==='7'&&$sp->getAttributes()['urn:roles']===['APP_ADMIN']&&$sp->getAttributes()['username']===['fixture-user'],'Encryption changed identity or service roles');
 $wrong=new OneLogin\Saml2\Response($settings($otherPrivate),base64_encode($xml));check(!$wrong->isValid($request['id']),'Unrelated private key decrypted assertion');
 if(isset($previous))check($xml!==$previous,'Successive responses were identical');$previous=$xml;
}
ProductionPortal\changeConnectedServiceKey($db,$id,false);$before=$db->query('SELECT * FROM portal_clients')->fetchAll(PDO::FETCH_ASSOC);
check((bool)samlEncryptionSettings($db,$id)['enabled'],'API key rotation disabled assertion encryption');
saveConnectedService($db,$fields);check((bool)samlEncryptionSettings($db,$id)['enabled'],'Legacy service form disabled encryption');
$encoded=static fn($pem)=>preg_replace('/-----[^-]+-----|\s+/','',$pem);
$metadata='<EntityDescriptor xmlns="urn:oasis:names:tc:SAML:2.0:metadata" entityID="'.$entity.'"><SPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">';
foreach([['signing',$otherPublic],['encryption',$public],['',$otherPublic],['encryption',certificate(2048,0)[1]]] as [$use,$pem])$metadata.='<KeyDescriptor'.($use?' use="'.$use.'"':'').'><ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#"><ds:X509Data><ds:X509Certificate>'.$encoded($pem).'</ds:X509Certificate></ds:X509Data></ds:KeyInfo></KeyDescriptor>';
$metadata.='<AssertionConsumerService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="'.$acs.'" index="0"/></SPSSODescriptor></EntityDescriptor>';
$entries=parseServiceMetadata($metadata);check(count($entries[0]['encryption_certificates'])===3,'Metadata lost encryption rollover certificate or accepted signing-only certificate twice');
check($entries[0]['encryption_certificates'][2]['valid_now']===false,'Expired rollover certificate was not labelled');
check(count($entries[0]['signing_certificates'])===1,'Signing-only certificate was not separately available for explicit adoption');
check($entries[0]['encryption_certificates'][0]['certificate']===spEncryptionCertificate($public),'Metadata changed public certificate');
check(samlEncryptionSettings($db,$id)['certificate']===spEncryptionCertificate($public),'Metadata preview silently replaced saved encryption configuration');
$db->prepare("UPDATE portal_client_encryption SET certificate='' WHERE client_id=?")->execute([$id]);
reject(fn()=>ProductionPortal\testSamlEncryption($db,$id));
try{samlResponse($db,$issuer,$makeRequest(),7);throw new RuntimeException('Missing certificate silently sent plaintext');}catch(DomainException $e){check($e->getCode()===503,'Unexpected encryption configuration error');}
saveConnectedService($db,$fields+['saml_encryption_present'=>'1','saml_sp_certificate'=>'']);
reject(fn()=>ProductionPortal\testSamlEncryption($db,$id));
$request=$makeRequest();$sp=new OneLogin\Saml2\Response($settings($private,false),base64_encode(samlResponse($db,$issuer,$request,7)));check($sp->isValid($request['id']),'Explicitly disabling encryption broke existing SAML');
check($db->query('SELECT * FROM portal_clients')->fetchAll(PDO::FETCH_ASSOC)===$before,'Encryption changed coupling identity, key or endpoint');
ProductionPortal\changeConnectedServiceKey($db,$id,true);check((int)$db->query('SELECT COUNT(*) FROM portal_client_encryption')->fetchColumn()===0,'Service deletion retained orphan encryption configuration');
echo "PASS signed AES-GCM/RSA-OAEP assertions verified/decrypted by SP toolkit, required-encryption mode, identity/roles, certificate validation, metadata selection, legacy preservation and fail-closed configuration\n";
