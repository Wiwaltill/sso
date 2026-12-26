<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=$argv[1];$mode=$argv[2];
foreach(['local','settings','profile','email','connected-services','connected-api'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
$db=ProductionPortal\portalDb($root);ProductionPortal\initializeConnectedServices($db);ProductionPortal\samlBoot();
$config=require $root.'/config.local.php';$issuer=$config['portal_url'];$entity='https://wordpress.example.org/';$slo=$entity.'wp-login.php?saml_sls';$acs=$entity.'wp-login.php?saml_acs';$client=str_repeat('a',64);
if(in_array($mode,['redirect','post'],true)){
    if(!is_file($root.'/sp.key')){
        $options=['config'=>__DIR__.'/../src/saml/openssl.cnf','digest_alg'=>'sha256'];$key=openssl_pkey_new($options+['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);$csr=openssl_csr_new(['commonName'=>'Test SP'],$key,$options);$cert=openssl_csr_sign($csr,null,$key,3,$options);openssl_pkey_export($key,$private,null,$options);openssl_x509_export($cert,$public);file_put_contents($root.'/sp.key',$private);file_put_contents($root.'/sp.crt',$public);
    }
    $db->prepare("INSERT OR IGNORE INTO portal_clients(id,secret_hash,name,description,url,callback,icon,saml_entity_id,api_enabled) VALUES(?,?,'External WordPress fixture','',?,?,'cloud',?,0)")->execute([$client,hash('sha256',str_repeat('b',64)),$entity,$acs,$entity]);
    $db->prepare('INSERT OR IGNORE INTO portal_client_users VALUES(?,1)')->execute([$client]);
    ProductionPortal\saveSamlLogoutMetadata($db,$client,['saml_logout_metadata'=>json_encode(['entity'=>$entity,'single_logout'=>[$mode=>$slo],'signing_certificates'=>[file_get_contents($root.'/sp.crt')]])]);exit;
}
function parseMessage(array $query): SAML2\Message {
    $_GET=$query;$_REQUEST=$query;$_SERVER['QUERY_STRING']=http_build_query($query);return (new SAML2\HTTPRedirect())->receive();
}
function spSign(string $root,SAML2\Message $message):void {
    $key=new RobRichards\XMLSecLibs\XMLSecurityKey(RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,['type'=>'private']);$key->loadKey(file_get_contents($root.'/sp.key'));$message->setSignatureKey($key);$message->setCertificates([file_get_contents($root.'/sp.crt')]);
}
if($mode==='start'){
    $request=new SAML2\LogoutRequest();$sp=new SAML2\XML\saml\Issuer();$sp->setValue($entity);$request->setIssuer($sp);$request->setDestination(ProductionPortal\withQuery($issuer,['saml'=>'slo']));$request->setNotOnOrAfter(time()+120);$name=new SAML2\XML\saml\NameID();$name->setValue('1');$name->setFormat(SAML2\Constants::NAMEID_PERSISTENT);$request->setNameId($name);$request->setSessionIndexes(['_fixture-session']);$request->setRelayState('fixture-return');spSign($root,$request);file_put_contents($root.'/origin-id',$request->getId());echo (new SAML2\HTTPRedirect())->getRedirectURL($request);exit;
}
$data=json_decode(file_get_contents($root.'/request.json'),true);$query=$data['query'];
if(isset($query['SAMLRequest'])){
    if($data['post']){$doc=new DOMDocument();$doc->loadXML(base64_decode($query['SAMLRequest']));$message=SAML2\Message::fromXML($doc->documentElement);}else $message=parseMessage($query);
    $key=new RobRichards\XMLSecLibs\XMLSecurityKey(RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,['type'=>'public']);$key->loadKey(ProductionPortal\samlCredentials($db)['certificate'],false,true);
    if(!$message instanceof SAML2\LogoutRequest||!$message->validate($key)||$message->getNameId()->getValue()!=='1'||$message->getSessionIndexes()!==['_fixture-session'])throw new RuntimeException('Invalid IdP logout request');
    $response=new SAML2\LogoutResponse();$sp=new SAML2\XML\saml\Issuer();$sp->setValue($entity);$response->setIssuer($sp);$response->setDestination(ProductionPortal\withQuery($issuer,['saml'=>'slo']));$response->setInResponseTo($mode==='bad'?'_wrong-request':$message->getId());$response->setStatus(['Code'=>SAML2\Constants::STATUS_SUCCESS]);$response->setRelayState($query['RelayState']);spSign($root,$response);
    echo json_encode($data['post']?['post'=>true,'url'=>$response->getDestination(),'payload'=>base64_encode($response->toSignedXML()->ownerDocument->saveXML()),'relay'=>$query['RelayState']]:['post'=>false,'url'=>(new SAML2\HTTPRedirect())->getRedirectURL($response)]);exit;
}
$message=parseMessage($query);$key=new RobRichards\XMLSecLibs\XMLSecurityKey(RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,['type'=>'public']);$key->loadKey(ProductionPortal\samlCredentials($db)['certificate'],false,true);
if(!$message instanceof SAML2\LogoutResponse||!$message->validate($key)||$message->getInResponseTo()!==file_get_contents($root.'/origin-id'))throw new RuntimeException('Invalid IdP logout response');
echo json_encode(['complete'=>true]);
