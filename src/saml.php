<?php
declare(strict_types=1);

namespace ProductionPortal;

use PDO;
use DomainException;
require_once __DIR__.'/saml-consent.php';

final class SamlLoginExpired extends DomainException {}

function samlAvailable(): bool
{
    return PHP_VERSION_ID >= 80300 && extension_loaded('openssl') && extension_loaded('dom') && extension_loaded('zlib');
}

function samlInitialize(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_saml_key (id INTEGER PRIMARY KEY CHECK(id=1), private_key TEXT NOT NULL, certificate TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_saml_requests (id TEXT PRIMARY KEY, expires INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_saml_codes (code TEXT PRIMARY KEY, client_id TEXT NOT NULL, key_hash TEXT NOT NULL, user_id INTEGER NOT NULL, expires INTEGER NOT NULL)');
}

function samlCredentials(PDO $db): array
{
    if (!samlAvailable()) throw new DomainException('SAML benötigt PHP 8.3+, OpenSSL, DOM und zlib.', 503);
    samlInitialize($db);
    $row = $db->query('SELECT private_key, certificate FROM portal_saml_key WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $options=['config'=>__DIR__.'/saml/openssl.cnf','digest_alg'=>'sha256'];
        $key = openssl_pkey_new($options+['private_key_type'=>OPENSSL_KEYTYPE_RSA, 'private_key_bits'=>3072]);
        $csr = $key ? openssl_csr_new(['commonName'=>'Production Portal SAML'], $key, $options) : false;
        $cert = $csr ? openssl_csr_sign($csr, null, $key, 1825, $options) : false;
        if (!$cert || !openssl_pkey_export($key, $private, null, $options) || !openssl_x509_export($cert, $public)) throw new DomainException('Das SAML-Zertifikat konnte nicht erstellt werden.', 503);
        $db->prepare('INSERT OR IGNORE INTO portal_saml_key VALUES (1, ?, ?)')->execute([$private, $public]);
        $row = $db->query('SELECT private_key, certificate FROM portal_saml_key WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    }
    $info=openssl_x509_parse($row['certificate']);
    if(!$info || ($info['validTo_time_t']??0)<=time() || ($info['validFrom_time_t']??PHP_INT_MAX)>time())throw new DomainException('Das SAML-Signaturzertifikat ist nicht gültig. Bitte die Portalverwaltung prüfen.',503);
    return $row;
}

function samlCertificateInfo(PDO $db): array
{
    samlInitialize($db);
    $pem=$db->query('SELECT certificate FROM portal_saml_key WHERE id=1')->fetchColumn();
    if(!is_string($pem))$pem=samlCredentials($db)['certificate'];
    $info=openssl_x509_parse($pem);
    return ['expires'=>(int)($info['validTo_time_t']??0),'valid'=>$info!==false && ($info['validTo_time_t']??0)>time() && ($info['validFrom_time_t']??PHP_INT_MAX)<=time()];
}

function samlRotate(PDO $db): void
{
    samlInitialize($db);$db->beginTransaction();
    try{
        $db->exec('DELETE FROM portal_saml_key');samlCredentials($db);
        $db->exec('DELETE FROM portal_saml_codes');$db->commit();
    }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

function samlConfiguration(PDO $db, string $issuer, string $entity, string $callback): ?array
{
    if (!samlAvailable()) return null;
    $key = samlCredentials($db);
    return ['entity_id'=>$issuer, 'sso_url'=>withQuery($issuer, ['saml'=>'sso']),
        'metadata_url'=>withQuery($issuer, ['saml'=>'metadata']), 'slo_url'=>withQuery($issuer,['saml'=>'slo']), 'certificate'=>$key['certificate'],
        'sp_entity_id'=>$entity, 'acs_url'=>$callback];
}

function samlBoot(): void
{
    static $ready = false;
    if ($ready) return;
    if (!samlAvailable()) throw new DomainException('SAML benötigt PHP 8.3+, OpenSSL, DOM und zlib.', 503);
    require_once __DIR__.'/saml/vendor/autoload.php';
    \SAML2\Compat\ContainerSingleton::setContainer(new class extends \SAML2\Compat\AbstractContainer {
        public function getLogger(): \Psr\Log\LoggerInterface { return new \Psr\Log\NullLogger(); }
        public function generateId(): string { return '_'.bin2hex(random_bytes(24)); }
        public function debugMessage($message, string $type): void {}
        public function redirect(string $url, array $data = []): void { throw new \LogicException('Use portal transport.'); }
        public function postRedirect(string $url, array $data = []): void { throw new \LogicException('Use portal transport.'); }
        public function getTempDir(): string { return sys_get_temp_dir(); }
        public function writeFile(string $filename, string $data, ?int $mode = null): void { throw new \LogicException('File transport disabled.'); }
        public function getInflateSizeLimit(): int { return 65536; }
    });
    $ready = true;
}

// Only registered ACS destinations are used. Requests cannot introduce a new target.
function samlRequest(PDO $db, string $issuer, array $query): array
{
    samlBoot();
    samlInitialize($db);
    $encoded = $query['SAMLRequest'] ?? null;
    $relay = $query['RelayState'] ?? '';
    if (!is_string($encoded) || strlen($encoded)>32768 || !is_string($relay) || strlen($relay)>80
        || preg_match('/[\x00-\x1f\x7f]/', $relay)) throw new DomainException('Ungültige SAML-Anfrage.', 400);
    $bytes = base64_decode($encoded, true);
    $xml = $bytes === false ? false : @gzinflate($bytes, 65536);
    if (!is_string($xml) || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) throw new DomainException('Ungültige SAML-Anfrage.', 400);
    $doc = \SimpleSAML\XML\DOMDocumentFactory::fromString($xml);
    $request = \SAML2\Message::fromXML($doc->documentElement);
    if (!$request instanceof \SAML2\AuthnRequest || !preg_match('/\A[a-zA-Z_][a-zA-Z0-9._-]{10,127}\z/', $request->getId())
        || abs(time()-$request->getIssueInstant())>600
        || $request->getDestination() !== withQuery($issuer, ['saml'=>'sso'])
        || ($request->getProtocolBinding() !== null && $request->getProtocolBinding() !== \SAML2\Constants::BINDING_HTTP_POST)
        || $request->getAssertionConsumerServiceIndex() !== null) {
        throw new DomainException('Diese SAML-Anfrage wird nicht unterstützt.', 400);
    }
    $context=$request->getRequestedAuthnContext();
    if($context!==null && (array_diff($context['AuthnContextClassRef']??[],['urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport','urn:oasis:names:tc:SAML:2.0:ac:classes:Unspecified']) || !in_array($context['Comparison']??'exact',['exact','minimum'],true)))throw new DomainException('Die angeforderte Anmeldestärke wird nicht unterstützt.',400);
    $entity = $request->getIssuer()?->getValue();
    $stmt = $db->prepare("SELECT * FROM portal_clients WHERE COALESCE(saml_entity_id,'urn:production-portal:service:' || id)=?");
    $stmt->execute([$entity]);
    $clients = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($clients)!==1 || ($request->getAssertionConsumerServiceURL() !== null && $request->getAssertionConsumerServiceURL() !== $clients[0]['callback'])) throw new DomainException('Der SAML-Dienst oder seine Rücksprungadresse ist nicht registriert.', 400);
    $policy = $request->getNameIdPolicy();
    if (isset($policy['Format']) && !in_array($policy['Format'], [\SAML2\Constants::NAMEID_PERSISTENT, \SAML2\Constants::NAMEID_UNSPECIFIED], true)) throw new DomainException('Der Dienst benötigt eine stabile SAML-Kennung.', 400);
    return ['id'=>$request->getId(), 'client'=>$clients[0]['id'], 'key_hash'=>$clients[0]['secret_hash'],
        'entity'=>$entity, 'acs'=>$clients[0]['callback'], 'relay'=>$relay, 'expires'=>time()+600,
        'force'=>$request->getForceAuthn(), 'passive'=>$request->getIsPassive()];
}

function samlLoginData(PDO $db,array $request,int $userId): array
{
    if (($request['expires']??0)<=time()) throw new SamlLoginExpired('Die SAML-Anmeldung ist abgelaufen. Bitte erneut im Dienst starten.', 400);
    // Recheck the service, active account and personal grant when issuing the assertion.
    $stmt=$db->prepare("SELECT u.*,c.name AS service_name FROM users u JOIN portal_client_users a ON a.user_id=u.id JOIN portal_clients c ON c.id=a.client_id
        WHERE u.id=? AND u.active=1 AND c.id=? AND c.secret_hash=? AND c.callback=? AND COALESCE(c.saml_entity_id,'urn:production-portal:service:' || c.id)=?");
    $stmt->execute([$userId,$request['client'],$request['key_hash'],$request['acs'],$request['entity']]);
    $user=$stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) throw new DomainException('Für dieses Konto ist der Dienst nicht freigegeben.', 403);
    $profile=connectedProfile($db,$request['client'],(string)$userId) ?? [];
    $display=trim(($profile['first_name']??'').' '.($profile['last_name']??'')) ?: $user['username'];
    $attributes=['username'=>[$user['username']], 'name'=>[$display],
        'email'=>[$profile['email']??''], 'first_name'=>[$profile['first_name']??''], 'last_name'=>[$profile['last_name']??'']];
    $roles=samlServiceRoles($db,$request['client'],$userId);
    if($roles!==null)$attributes['urn:roles']=$roles;
    return ['attributes'=>$attributes,'service'=>$user['service_name']];
}

function samlResponse(PDO $db, string $issuer, array $request, int $userId, ?array $confirmedFields=null): string
{
    samlBoot();
    samlInitialize($db);
    $identity=samlLoginData($db,$request,$userId);
    if($confirmedFields!==null && samlConsentFields($identity)!==$confirmedFields)throw new DomainException('Die übertragenen Datenfelder haben sich geändert. Bitte die Anmeldung erneut starten.',409);
    $keys=samlCredentials($db);
    $now=time(); $code=token();
    $assertion=new \SAML2\Assertion();
    $idp=new \SAML2\XML\saml\Issuer(); $idp->setValue($issuer);
    $assertion->setIssuer($idp);
    $name=new \SAML2\XML\saml\NameID(); $name->setValue((string)$userId); $name->setFormat(\SAML2\Constants::NAMEID_PERSISTENT);
    $assertion->setNameId($name);
    $assertion->setNotBefore($now-30); $assertion->setNotOnOrAfter($now+120);
    $assertion->setValidAudiences([$request['entity']]);
    $assertion->setAuthnInstant($now); $assertion->setSessionNotOnOrAfter($now+1800);
    $sessionIndex='_'.bin2hex(random_bytes(24));$assertion->setSessionIndex($sessionIndex);
    $assertion->setAuthnContextClassRef('urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport');
    $data=new \SAML2\XML\saml\SubjectConfirmationData();
    $data->setRecipient($request['acs']); $data->setInResponseTo($request['id']); $data->setNotOnOrAfter($now+120);
    $confirmation=new \SAML2\XML\saml\SubjectConfirmation();
    $confirmation->setMethod('urn:oasis:names:tc:SAML:2.0:cm:bearer'); $confirmation->setSubjectConfirmationData($data);
    $assertion->setSubjectConfirmation([$confirmation]);
    $attributes=$identity['attributes']+['portal_api_code'=>[$code]];
    $assertion->setAttributes($attributes);
    $key=new \RobRichards\XMLSecLibs\XMLSecurityKey(\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,['type'=>'private']);
    $key->loadKey($keys['private_key']);
    $assertion->setSignatureKey($key); $assertion->setCertificates([$keys['certificate']]);
    $encryption=samlEncryptionSettings($db,$request['client']);
    if($encryption['enabled']){
        try{$assertion=encryptedSamlAssertion($assertion,spEncryptionCertificate($encryption['certificate']));}
        catch(\Throwable $e){throw new DomainException('Die SAML-Assertion konnte nicht für den Dienst verschlüsselt werden. Bitte dessen Verschlüsselungszertifikat in der Portalverwaltung prüfen.',503);}
    }
    $response=new \SAML2\Response(); $response->setIssuer($idp);
    $response->setDestination($request['acs']); $response->setInResponseTo($request['id']);
    $response->setStatus(['Code'=>\SAML2\Constants::STATUS_SUCCESS]); $response->setAssertions([$assertion]);
    $response->setSignatureKey($key); $response->setCertificates([$keys['certificate']]);
    $xml=$response->toSignedXML()->ownerDocument->saveXML();
    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM portal_saml_requests WHERE expires<?')->execute([$now]);
        $db->prepare('DELETE FROM portal_saml_codes WHERE expires<?')->execute([$now]);
        $db->prepare('INSERT INTO portal_saml_requests VALUES (?,?)')->execute([$request['id'],$now+1200]);
        $db->prepare('INSERT INTO portal_saml_codes VALUES (?,?,?,?,?)')->execute([hash('sha256',$code),$request['client'],$request['key_hash'],$userId,$now+60]);
        bindServiceCode($db,$code,$request['client'],$userId);
        registerSamlParticipant($db,$request['client'],$userId,$sessionIndex);
        $db->commit();
    } catch (\Throwable $e) { if($db->inTransaction())$db->rollBack(); throw new DomainException('Die SAML-Anfrage wurde bereits verwendet.',400); }
    return $xml;
}

function samlRedeem(PDO $db, string $client, string $keyHash, mixed $code, mixed $sub): ?string
{
    if (!validToken($code) || !is_string($sub)) return null;
    samlInitialize($db);
    $stmt=$db->prepare('DELETE FROM portal_saml_codes WHERE code=? AND client_id=? AND key_hash=? AND user_id=? AND expires>?
        AND EXISTS(SELECT 1 FROM portal_client_users a JOIN users u ON a.user_id=u.id WHERE a.client_id=? AND u.id=portal_saml_codes.user_id AND u.active=1) RETURNING user_id');
    $stmt->execute([hash('sha256',$code),$client,$keyHash,$sub,time(),$client]);
    $user=$stmt->fetchColumn(); $stmt->closeCursor();
    return $user===false ? null : (string)$user;
}

function samlPost(string $acs, string $xml, string $relay, array $design=[], bool $hasLogo=false, string $service=""): never
{
    $nonce=base64_encode(random_bytes(24));
    require_once __DIR__ . '/saml-view.php';
    header('Content-Security-Policy: '.samlPostPolicy($acs,$nonce));
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
    echo samlPostPage($acs,$xml,$relay,$nonce,$design,$hasLogo,$service);
    exit;
}

function samlMetadata(PDO $db, string $issuer): string
{
    $cert=samlCredentials($db)['certificate'];
    $cert=preg_replace('/-----[^-]+-----|\s/', '', $cert);
    $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
    return '<?xml version="1.0" encoding="UTF-8"?><md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID="'.$e($issuer).'"><md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol" WantAuthnRequestsSigned="false"><md:KeyDescriptor use="signing"><ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#"><ds:X509Data><ds:X509Certificate>'.$cert.'</ds:X509Certificate></ds:X509Data></ds:KeyInfo></md:KeyDescriptor><md:NameIDFormat>urn:oasis:names:tc:SAML:2.0:nameid-format:persistent</md:NameIDFormat><md:SingleLogoutService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect" Location="'.$e(withQuery($issuer,['saml'=>'slo'])).'"/><md:SingleLogoutService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="'.$e(withQuery($issuer,['saml'=>'slo'])).'"/><md:SingleSignOnService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect" Location="'.$e(withQuery($issuer,['saml'=>'sso'])).'"/></md:IDPSSODescriptor></md:EntityDescriptor>';
}
