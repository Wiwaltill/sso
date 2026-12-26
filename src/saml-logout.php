<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;

function initializeSamlLogout(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_saml_logout_services(client_id TEXT PRIMARY KEY,policy TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_saml_participants(portal_session TEXT NOT NULL,client_id TEXT NOT NULL,user_id INTEGER NOT NULL,session_index TEXT NOT NULL,expires INTEGER NOT NULL,PRIMARY KEY(portal_session,client_id,session_index))');
    $db->exec('CREATE INDEX IF NOT EXISTS portal_saml_participants_sp ON portal_saml_participants(client_id,user_id,session_index)');
    $db->prepare('DELETE FROM portal_saml_participants WHERE expires<=?')->execute([time()]);
    $db->exec('CREATE TABLE IF NOT EXISTS portal_saml_logout_seen(id TEXT PRIMARY KEY,expires INTEGER NOT NULL)');
    $db->prepare('DELETE FROM portal_saml_logout_seen WHERE expires<=?')->execute([time()]);
}

function saveSamlLogoutMetadata(PDO $db,string $client,array $input): void
{
    if(!array_key_exists('saml_logout_metadata',$input))return;
    initializeSamlLogout($db);$raw=$input['saml_logout_metadata'];
    if(!is_string($raw)||strlen($raw)>100000)throw new \InvalidArgumentException('Ungültige SAML-Abmeldemetadaten.');
    $value=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    $s=$db->prepare('SELECT saml_entity_id,callback FROM portal_clients WHERE id=?');$s->execute([$client]);$service=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();
    if(!is_array($value)||($value['entity']??null)!==($service['saml_entity_id']??null))throw new \InvalidArgumentException('Die Abmeldemetadaten gehören nicht zur gespeicherten SP-Entity-ID.');
    $endpoints=[];foreach(['redirect','post','redirect_response','post_response'] as $name){$url=$value['single_logout'][$name]??null;if($url!==null){if(!is_string($url)||strlen($url)>2048)throw new \InvalidArgumentException('Ungültige Abmeldeadresse.');$endpoints[$name]=httpsUrl($url);}}
    $certificates=$value['signing_certificates']??[];if(!is_array($certificates)||count($certificates)>10)throw new \InvalidArgumentException('Ungültige SP-Signaturzertifikate.');
    $certs=[];foreach($certificates as $cert)$certs[]=spEncryptionCertificate(is_array($cert)?($cert['certificate']??''):$cert,false);
    $policy=['entity'=>$value['entity'],'callback'=>$service['callback'],'endpoints'=>$endpoints,'certificates'=>$certs];
    $db->prepare('INSERT INTO portal_saml_logout_services VALUES(?,?) ON CONFLICT(client_id) DO UPDATE SET policy=excluded.policy')->execute([$client,json_encode($policy,JSON_THROW_ON_ERROR)]);
}

function samlLogoutService(PDO $db,string $client): ?array
{
    initializeSamlLogout($db);$s=$db->prepare('SELECT l.policy,c.name,c.saml_entity_id,c.callback FROM portal_saml_logout_services l JOIN portal_clients c ON c.id=l.client_id WHERE c.id=?');$s->execute([$client]);$row=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();
    if(!$row)return null;$policy=json_decode($row['policy'],true);
    if(($policy['entity']??null)!==$row['saml_entity_id']||($policy['callback']??null)!==$row['callback'])return null;
    return $policy+['name'=>$row['name'],'client'=>$client];
}

function registerSamlParticipant(PDO $db,string $client,int $userId,string $index): void
{
    initializeSamlLogout($db);$session=$_SESSION['portal_session']??null;if(!validToken($session))return;
    $db->prepare('INSERT INTO portal_saml_participants VALUES(?,?,?,?,?)')->execute([$session,$client,$userId,$index,time()+31*86400]);
}

function samlLogoutRequest(PDO $db,string $issuer,array $service,string $subject,array $indexes): \SAML2\LogoutRequest
{
    samlBoot();$request=new \SAML2\LogoutRequest();$idp=new \SAML2\XML\saml\Issuer();$idp->setValue($issuer);$request->setIssuer($idp);
    $request->setDestination($service['endpoints']['redirect']??$service['endpoints']['post']);$request->setNotOnOrAfter(time()+120);
    $name=new \SAML2\XML\saml\NameID();$name->setValue($subject);$name->setFormat(\SAML2\Constants::NAMEID_PERSISTENT);$request->setNameId($name);$request->setSessionIndexes($indexes);
    samlSignLogoutMessage($db,$request);return $request;
}

function samlSignLogoutMessage(PDO $db,\SAML2\Message $message): void
{
    $keys=samlCredentials($db);$key=new \RobRichards\XMLSecLibs\XMLSecurityKey(\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,['type'=>'private']);$key->loadKey($keys['private_key']);$message->setSignatureKey($key);$message->setCertificates([$keys['certificate']]);
}

/** Use library binding validators; only logout responses may be unsigned and correlated. */
function samlVerifyLogoutSignature(\SAML2\Message $message,array $service,bool $required): void
{
    $signed=$message->isMessageConstructedWithSignature()||isset($_GET['Signature']);
    if(!$signed&&!$required)return;
    if($message->isMessageConstructedWithSignature()&&!in_array($message->getSignatureMethod(),[\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA384,\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA512],true))throw new \DomainException('Nicht unterstützte SAML-Signatur.',400);
    foreach($service['certificates'] as $certificate){
        try{$key=new \RobRichards\XMLSecLibs\XMLSecurityKey(\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,['type'=>'public']);$key->loadKey(spEncryptionCertificate($certificate),false,true);if($message->validate($key))return;}catch(\Throwable){}
    }
    throw new \DomainException('Die Signatur der SAML-Abmeldung konnte nicht bestätigt werden.',403);
}

function samlReadLogoutMessage(string $issuer): \SAML2\Message
{
    samlBoot();$field=isset($_REQUEST['SAMLRequest'])?'SAMLRequest':'SAMLResponse';$encoded=$_REQUEST[$field]??null;
    if(!is_string($encoded)||strlen($encoded)>100000)throw new \DomainException('Ungültige SAML-Abmeldenachricht.',400);
    if(isset($_GET['SigAlg'])&&!in_array($_GET['SigAlg'],[\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA384,\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA512],true))throw new \DomainException('Nicht unterstützte SAML-Signatur.',400);
    $bytes=base64_decode($encoded,true);$xml=($_SERVER['REQUEST_METHOD']??'')==='GET'&&$bytes!==false?@gzinflate($bytes,65536):$bytes;
    if(!is_string($xml)||strlen($xml)>65536||preg_match('/<!DOCTYPE|<!ENTITY/i',$xml))throw new \DomainException('Ungültige SAML-Abmeldenachricht.',400);
    $doc=\SimpleSAML\XML\DOMDocumentFactory::fromString($xml);
    if(($_SERVER['REQUEST_METHOD']??'')==='GET')$message=(new \SAML2\HTTPRedirect())->receive();
    else $message=\SAML2\Message::fromXML($doc->documentElement);
    $xp=new \DOMXPath($doc);$xp->registerNamespace('ds','http://www.w3.org/2000/09/xmldsig#');
    if($xp->query('./ds:Signature',$doc->documentElement)->length&&!$message->isMessageConstructedWithSignature())throw new \DomainException('Ungültige SAML-Signatur.',403);
    if((!$message instanceof \SAML2\LogoutRequest&&!$message instanceof \SAML2\LogoutResponse)||abs(time()-$message->getIssueInstant())>300||$message->getDestination()!==withQuery($issuer,['saml'=>'slo']))throw new \DomainException('Die SAML-Abmeldung ist ungültig oder abgelaufen.',400);
    if($message instanceof \SAML2\LogoutRequest&&$message->getNotOnOrAfter()!==null&&$message->getNotOnOrAfter()<=time())throw new \DomainException('Die SAML-Abmeldeanfrage ist abgelaufen.',400);
    return $message;
}

function samlValidateLogoutResponse(\SAML2\LogoutResponse $response,array $pending,mixed $relay,string $issuer): bool
{
    if(!is_string($relay)||!hash_equals($pending['relay'],$relay)||$pending['expires']<=time()||$response->getInResponseTo()!==$pending['id']||$response->getIssuer()?->getValue()!==$pending['service']['entity']||$response->getDestination()!==withQuery($issuer,['saml'=>'slo'])||abs(time()-$response->getIssueInstant())>300)throw new \DomainException('Die SAML-Abmeldeantwort gehört nicht zu diesem Vorgang.',400);
    samlVerifyLogoutSignature($response,$pending['service'],false);
    $status=$response->getStatus();
    return ($status['Code']??null)===\SAML2\Constants::STATUS_SUCCESS&&empty($status['SubCode']);
}
