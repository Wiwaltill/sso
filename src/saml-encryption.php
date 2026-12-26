<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;
use InvalidArgumentException;

function initializeSamlEncryption(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS portal_client_encryption (client_id TEXT PRIMARY KEY, enabled INTEGER NOT NULL DEFAULT 0, certificate TEXT NOT NULL DEFAULT '')");
}

function spEncryptionCertificate(mixed $value,bool $validNow=true): string
{
    if(!is_string($value)||strlen($value)>32768||!preg_match('/\A\s*-----BEGIN CERTIFICATE-----\s*[A-Za-z0-9+\/=\r\n\t ]+\s*-----END CERTIFICATE-----\s*\z/',$value))throw new InvalidArgumentException('Bitte ausschließlich das öffentliche X.509-Zertifikat des Dienstes im PEM-Format eintragen, keinen privaten Schlüssel.');
    if(!function_exists('openssl_x509_read'))throw new InvalidArgumentException('Für SAML-Verschlüsselung wird die PHP-Erweiterung OpenSSL benötigt.');
    $cert=@openssl_x509_read($value);$info=$cert?openssl_x509_parse($cert):false;
    $key=$cert?openssl_pkey_get_public($cert):false;$details=$key?openssl_pkey_get_details($key):false;
    if(!$info||!$details||$details['type']!==OPENSSL_KEYTYPE_RSA||$details['bits']<2048||$details['bits']>8192)throw new InvalidArgumentException('Das Verschlüsselungszertifikat muss einen RSA-Schlüssel mit 2048 bis 8192 Bit enthalten.');
    $usage=$info['extensions']['keyUsage']??null;
    if(is_string($usage)&&!str_contains($usage,'Key Encipherment'))throw new InvalidArgumentException('Dieses Zertifikat ist nicht für Schlüsselverschlüsselung (Key Encipherment) vorgesehen.');
    if($validNow&&(($info['validFrom_time_t']??PHP_INT_MAX)>time()||($info['validTo_time_t']??0)<=time()))throw new InvalidArgumentException('Das Verschlüsselungszertifikat des Dienstes ist abgelaufen oder noch nicht gültig.');
    if(!openssl_x509_export($cert,$pem))throw new InvalidArgumentException('Das Verschlüsselungszertifikat konnte nicht gelesen werden.');
    return $pem;
}

function samlEncryptionSettings(PDO $db,string $client): array
{
    $stmt=$db->prepare('SELECT enabled,certificate FROM portal_client_encryption WHERE client_id=?');$stmt->execute([$client]);
    return $stmt->fetch(PDO::FETCH_ASSOC)?:['enabled'=>0,'certificate'=>''];
}

function saveSamlEncryption(PDO $db,string $client,array $input): void
{
    if(!isset($input['saml_encryption_present']))return;
    $enabled=isset($input['saml_encrypt']);$certificate=$input['saml_sp_certificate']??'';
    if(!is_string($certificate))throw new InvalidArgumentException('Bitte ein öffentliches SP-Zertifikat eingeben.');
    $certificate=trim($certificate);
    if($enabled||$certificate!=='')$certificate=spEncryptionCertificate($certificate,$enabled);
    $db->prepare('INSERT INTO portal_client_encryption VALUES (?,?,?) ON CONFLICT(client_id) DO UPDATE SET enabled=excluded.enabled,certificate=excluded.certificate')->execute([$client,(int)$enabled,$certificate]);
}

function encryptedSamlAssertion(\SAML2\Assertion $assertion,string $certificate): \SAML2\EncryptedAssertion
{
    // Sign the complete assertion first, encrypt it with a fresh library-generated session key,
    // then let the response library sign the enclosing response including the ciphertext.
    $transport=new \RobRichards\XMLSecLibs\XMLSecurityKey(\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_OAEP_MGF1P,['type'=>'public']);
    $transport->loadKey($certificate,false,true);
    $session=new \RobRichards\XMLSecLibs\XMLSecurityKey(\RobRichards\XMLSecLibs\XMLSecurityKey::AES256_GCM);
    $session->generateSessionKey();
    $enc=new \RobRichards\XMLSecLibs\XMLSecEnc();$enc->setNode($assertion->toXML());$enc->type=\RobRichards\XMLSecLibs\XMLSecEnc::Element;
    $enc->encryptKey($transport,$session);
    $data=$enc->encryptNode($session,false);
    $doc=new \DOMDocument();$wrapper=$doc->createElementNS('urn:oasis:names:tc:SAML:2.0:assertion','saml:EncryptedAssertion');$doc->appendChild($wrapper);
    $wrapper->appendChild($doc->importNode($data,true));
    return new \SAML2\EncryptedAssertion($wrapper);
}

function testSamlEncryption(PDO $db,mixed $client): array
{
    if(!validToken($client))throw new InvalidArgumentException('Bitte zuerst einen Dienst speichern und auswählen.');
    $stmt=$db->prepare('SELECT 1 FROM portal_clients WHERE id=?');$stmt->execute([$client]);$exists=$stmt->fetchColumn();$stmt->closeCursor();
    if(!$exists)throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
    $settings=samlEncryptionSettings($db,$client);
    if(!$settings['enabled'])throw new InvalidArgumentException('Die gespeicherte Assertion-Verschlüsselung ist deaktiviert. Bitte aktivieren und speichern, danach erneut testen.');
    $certificate=spEncryptionCertificate($settings['certificate']);
    samlBoot();$keys=samlCredentials($db);
    try{
        // Deliberately unusable for authentication: synthetic issuer/subject/audience,
        // expired validity, no authentication statement and a non-success response.
        $issuer=new \SAML2\XML\saml\Issuer();$issuer->setValue('urn:production-portal:diagnostic-only');
        $assertion=new \SAML2\Assertion();$assertion->setIssuer($issuer);
        $subject=new \SAML2\XML\saml\NameID();$subject->setValue('urn:production-portal:diagnostic:not-a-user');$assertion->setNameId($subject);
        $assertion->setNotBefore(time()-120);$assertion->setNotOnOrAfter(time()-60);
        $assertion->setValidAudiences(['urn:production-portal:diagnostic:never-authenticate']);
        $assertion->setAttributes(['diagnostic'=>['synthetic-test-only']]);
        $signing=new \RobRichards\XMLSecLibs\XMLSecurityKey(\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,['type'=>'private']);$signing->loadKey($keys['private_key']);
        $assertion->setSignatureKey($signing);$assertion->setCertificates([$keys['certificate']]);
        $encrypted=encryptedSamlAssertion($assertion,$certificate);
        $response=new \SAML2\Response();$response->setIssuer($issuer);$response->setStatus(['Code'=>\SAML2\Constants::STATUS_RESPONDER]);
        $response->setAssertions([$encrypted]);$response->setSignatureKey($signing);$response->setCertificates([$keys['certificate']]);
        $element=$response->toSignedXML();$xp=new \DOMXPath($element->ownerDocument);
        $xp->registerNamespace('a','urn:oasis:names:tc:SAML:2.0:assertion');$xp->registerNamespace('e','http://www.w3.org/2001/04/xmlenc#');
        if($xp->query('//a:EncryptedAssertion')->length!==1||$xp->query('//a:Assertion')->length!==0
            ||$xp->evaluate('string(//e:EncryptedData/e:EncryptionMethod/@Algorithm)')!==\RobRichards\XMLSecLibs\XMLSecurityKey::AES256_GCM
            ||$xp->evaluate('string(//e:EncryptedKey/e:EncryptionMethod/@Algorithm)')!==\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_OAEP_MGF1P)throw new \RuntimeException('Unexpected diagnostic envelope');
        $verification=new \RobRichards\XMLSecLibs\XMLSecurityKey(\RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,['type'=>'public']);$verification->loadKey($keys['certificate'],false,true);
        if(!\SAML2\Message::fromXML($element)->validate($verification))throw new \RuntimeException('Diagnostic signature validation failed');
    }catch(\Throwable){throw new \DomainException('Der lokale Verschlüsselungstest ist fehlgeschlagen. Bitte die SAML-Konfiguration und PHP-Erweiterungen prüfen.',503);}
    // Never return or store the test XML, keys, user data or a live login code.
    return ['checks'=>['Öffentliches SP-Zertifikat gültig.','Test-Assertion vollständig mit AES-256-GCM und RSA-OAEP verschlüsselt.','Keine unverschlüsselte Assertion in der Testantwort.','Signatur der Testantwort erfolgreich geprüft.'],
        'fingerprint'=>openssl_x509_fingerprint($certificate,'sha256'),
        'scope'=>'Geprüft wurden die gespeicherten Portal-Einstellungen. Ob WordPress mit seinem privaten Schlüssel entschlüsseln kann, muss eine echte WordPress-Anmeldung bestätigen. Es wurde keine Anmeldung ausgelöst und es wurden keine Daten an WordPress gesendet.'];
}
