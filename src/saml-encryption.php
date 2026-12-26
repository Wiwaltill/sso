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
