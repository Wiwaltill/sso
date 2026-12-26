<?php
declare(strict_types=1);
namespace ProductionPortal;
require_once __DIR__.'/saml-encryption.php';
use PDO;
use PortalSuitePairing\Http;
require_once __DIR__.'/portal-pairing/Http.php';

function initializeServicePairing(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_keys (client_id TEXT NOT NULL, key_hash TEXT NOT NULL, primary_hash TEXT NOT NULL, PRIMARY KEY(client_id,key_hash));
        CREATE TABLE IF NOT EXISTS portal_pair_codes (code_hash TEXT PRIMARY KEY, client_id TEXT NOT NULL, key_hash TEXT NOT NULL, primary_hash TEXT NOT NULL, challenge TEXT NOT NULL, callback TEXT NOT NULL, expires INTEGER NOT NULL)');
}
function pairingToolPath(mixed $application,mixed $path=null): string
{
    if(!is_string($application)||!preg_match('/\A[a-z0-9][a-z0-9-]{1,63}\z/',$application))throw new \DomainException('Ungültige Anwendungskennung.',400);
    $known=['power-planner'=>'settings','vcard-cms'=>'admin/settings.php','production-cloud'=>'index.php?page=settings','tourlabel-creator'=>'index.php?page=system','rider-generator'=>'index.php?page=system'];
    $expected=$known[$application]??$path??'settings';
    $allowed=['settings','settings.php','admin/settings.php','system','system.php','index.php?page=system','index.php?page=settings'];
    if(!is_string($expected)||!in_array($expected,$allowed,true)||($path!==null&&$path!==$expected))throw new \DomainException('Die Rückkehr muss zu einer unterstützten Einstellungsroute des Tools führen.',400);
    return $expected;
}
function pairingRequest(array $input): array
{
    $apps=['power-planner'=>'Stromplaner','production-cloud'=>'Production Cloud','tourlabel-creator'=>'Tourlabel Creator','vcard-cms'=>'vCard CMS','rider-generator'=>'Rider Generator'];
    $app=$input['application']??null;
    pairingToolPath($app);
    $name=$apps[$app]??$input['name']??$app;
    if(!is_string($name)||trim($name)===''||strlen($name)>150||preg_match('/[\x00-\x1f\x7f]/',$name))throw new \DomainException('Ungültiger Anwendungsname.',400);
    foreach(['state','challenge','key_hash'] as $field)if(!validToken($input[$field]??null))throw new \DomainException('Ungültige Einrichtungsanfrage.',400);
    $url=Http::url($input['url']??null);$callback=Http::url($input['callback']??null);$return=Http::url($input['return_uri']??null);
    $base=rtrim($url,'/');
    if(parse_url($url,PHP_URL_QUERY)!==null||$callback!==$base.'/portal-login'||!str_starts_with($return,$base.'/')||parse_url($return,PHP_URL_HOST)!==parse_url($url,PHP_URL_HOST))throw new \DomainException('Start-, Anmelde- und Einstellungsadresse passen nicht zusammen.',400);
    pairingToolPath($app,substr($return,strlen($base)+1));
    return ['application'=>$app,'name'=>$name,'url'=>$url,'callback'=>$callback,'return_uri'=>$return,'state'=>$input['state'],'challenge'=>$input['challenge'],'key_hash'=>$input['key_hash'],'expires'=>time()+600];
}
function approveServicePairing(PDO $db,array $p,array $users): string
{
    initializeServicePairing($db);
    if(($p['expires']??0)<=time())throw new \DomainException('Die Einrichtung ist abgelaufen. Bitte im Tool neu starten.',400);
    // Revalidate session data through the same URL rules; it is never an arbitrary redirect.
    pairingRequest($p);
    $s=$db->prepare('SELECT * FROM portal_clients WHERE callback=?');$s->execute([$p['callback']]);$matches=$s->fetchAll(PDO::FETCH_ASSOC);
    if(count($matches)>1)throw new \DomainException('Mehrere Dienste verwenden diese Rücksprungadresse. Bitte die manuelle Kopplung nutzen.',400);
    $existing=$matches[0]??null;
    if($existing&&(empty($existing['api_enabled'])||!empty($existing['saml_entity_id'])||($existing['application_id']&&$existing['application_id']!==$p['application'])))throw new \DomainException('Diese Adresse gehört zu einem anders konfigurierten Dienst. Seine Einstellungen bleiben unverändert.',400);
    // Existing service grants are deliberately not rewritten by a repeated setup.
    $db->beginTransaction();
    try{
        if(!$existing){
            if($p['application']==='vcard-cms'){
                $activeAdmins=$db->query('SELECT CAST(id AS TEXT) FROM users WHERE active=1 AND admin=1')->fetchAll(PDO::FETCH_COLUMN);
                if(!array_intersect($activeAdmins,$users))throw new \DomainException('Für das vCard CMS bitte mindestens einen aktiven Portaladministrator freigeben.',400);
            }
            $icons=['power-planner'=>'plug','production-cloud'=>'cloud','tourlabel-creator'=>'box','vcard-cms'=>'users','rider-generator'=>'music'];
            $credentials=saveConnectedService($db,['name'=>$p['name'],'description'=>'','url'=>$p['url'],'callback'=>$p['callback'],'icon'=>$icons[$p['application']]??'globe','initial_access_present'=>'1','initial_users'=>$users],false);
            $s=$db->prepare('SELECT * FROM portal_clients WHERE id=?');$s->execute([$credentials['id']]);$existing=$s->fetch(PDO::FETCH_ASSOC);
        }
        $db->prepare('UPDATE portal_clients SET application_id=? WHERE id=?')->execute([$p['application'],$existing['id']]);
        $db->prepare('DELETE FROM portal_pair_codes WHERE expires<=?')->execute([time()]);
        $code=token();$db->prepare('INSERT INTO portal_pair_codes VALUES(?,?,?,?,?,?,?)')->execute([hash('sha256',$code),$existing['id'],$p['key_hash'],$existing['secret_hash'],$p['challenge'],$p['callback'],time()+120]);
        $db->commit();return withQuery($p['return_uri'],['portal_pair_code'=>$code,'portal_pair_state'=>$p['state']]);
    }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function redeemServicePairing(PDO $db,mixed $code,mixed $verifier,string $issuer): ?array
{
    initializeServicePairing($db);
    if(!validToken($code)||!validToken($verifier))return null;
    $db->beginTransaction();
    try{
        $s=$db->prepare('DELETE FROM portal_pair_codes WHERE code_hash=? AND challenge=? AND expires>? AND EXISTS(SELECT 1 FROM portal_clients c WHERE c.id=portal_pair_codes.client_id AND c.secret_hash=portal_pair_codes.primary_hash AND c.callback=portal_pair_codes.callback AND c.api_enabled=1) RETURNING *');
        $s->execute([hash('sha256',$code),hash('sha256',$verifier),time()]);$row=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();
        if(!$row){$db->commit();return null;}
        $db->prepare('INSERT OR IGNORE INTO portal_client_keys(client_id,key_hash,primary_hash) VALUES(?,?,?)')->execute([$row['client_id'],$row['key_hash'],$row['primary_hash']]);
        $db->commit();
        return ['issuer'=>$issuer,'client_id'=>$row['client_id'],'redirect_uri'=>$row['callback'],'key_hash'=>$row['key_hash']];
    }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}

}

function authenticatedPairingClient(PDO $db,string $id,string $key): ?array
{
    initializeServicePairing($db);
    $s=$db->prepare('SELECT secret_hash,callback,saml_entity_id FROM portal_clients WHERE id=? AND api_enabled=1');
    $s->execute([$id]);$client=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();if(!$client)return null;
    $hash=hash('sha256',$key);
    if(hash_equals($client['secret_hash'],$hash))return $client;
    $s=$db->prepare('SELECT 1 FROM portal_client_keys WHERE client_id=? AND key_hash=? AND primary_hash=?');
    $s->execute([$id,$hash,$client['secret_hash']]);return $s->fetchColumn()?$client:null;
}

require_once __DIR__.'/saml-logout.php';

function parseServiceMetadata(string $xml): array
{
    if(strlen($xml)>1024*1024||preg_match('/<!DOCTYPE|<!ENTITY/i',$xml))throw new \InvalidArgumentException('Metadaten mit DTD oder externen Entitäten sind nicht erlaubt.');
    $old=libxml_use_internal_errors(true);
    try{
        $doc=new \DOMDocument();
        if(!$doc->loadXML($xml,LIBXML_NONET))throw new \InvalidArgumentException('Die Datei enthält keine gültigen SAML-Metadaten.');
        foreach([$doc->documentElement] as $node)if($node&&$node->hasAttribute('validUntil')){
            $until=strtotime($node->getAttribute('validUntil'));if($until===false||$until<=time())throw new \InvalidArgumentException('Die SAML-Metadaten sind abgelaufen oder enthalten ein ungültiges Ablaufdatum.');
        }
        $xp=new \DOMXPath($doc);$xp->registerNamespace('md','urn:oasis:names:tc:SAML:2.0:metadata');$xp->registerNamespace('ds','http://www.w3.org/2000/09/xmldsig#');
        $entities=$xp->query('/md:EntityDescriptor | /md:EntitiesDescriptor/md:EntityDescriptor');$services=[];
        foreach($entities as $entity){
            if($entity->hasAttribute('validUntil')){$until=strtotime($entity->getAttribute('validUntil'));if($until===false||$until<=time())throw new \InvalidArgumentException('Die SAML-Metadaten sind abgelaufen.');}
            $descriptors=$xp->query('./md:SPSSODescriptor',$entity);
            if($descriptors->length!==1||!in_array('urn:oasis:names:tc:SAML:2.0:protocol',preg_split('/\s+/',trim($descriptors->item(0)->getAttribute('protocolSupportEnumeration'))),true))continue;
            $id=$entity->getAttribute('entityID');
            if(strlen($id)>2048||!preg_match('~\A(?:https://|urn:)[^\x00-\x20\x7f<>"\\\\]+\z~',$id))throw new \InvalidArgumentException('Ungültige SP-Entity-ID in den Metadaten.');
            $certificates=[];
            foreach($xp->query('./md:SPSSODescriptor/md:KeyDescriptor[not(@use) or @use="encryption"]/ds:KeyInfo/ds:X509Data/ds:X509Certificate',$entity) as $certNode){
                $raw=preg_replace('/\s+/','',$certNode->textContent);
                $pem=spEncryptionCertificate("-----BEGIN CERTIFICATE-----\n".chunk_split($raw,64,"\n")."-----END CERTIFICATE-----\n",false);
                $fingerprint=openssl_x509_fingerprint($pem,'sha256');
                $certInfo=openssl_x509_parse($pem);
                $certificates[$fingerprint]=['certificate'=>$pem,'fingerprint'=>$fingerprint,'expires'=>(int)$certInfo['validTo_time_t'],'valid_now'=>$certInfo['validFrom_time_t']<=time()&&$certInfo['validTo_time_t']>time()];
                if(count($certificates)>10)throw new \InvalidArgumentException('Die Metadaten enthalten zu viele Verschlüsselungszertifikate.');
            }
            $signingCertificates=[];
            foreach($xp->query('./md:SPSSODescriptor/md:KeyDescriptor[not(@use) or @use="signing"]/ds:KeyInfo/ds:X509Data/ds:X509Certificate',$entity) as $certNode){
                $raw=preg_replace('/\s+/','',$certNode->textContent);
                try{$pem=spEncryptionCertificate("-----BEGIN CERTIFICATE-----\n".chunk_split($raw,64,"\n")."-----END CERTIFICATE-----\n",false);}
                catch(\InvalidArgumentException){continue;}
                $fingerprint=openssl_x509_fingerprint($pem,'sha256');$certInfo=openssl_x509_parse($pem);
                $signingCertificates[$fingerprint]=['certificate'=>$pem,'fingerprint'=>$fingerprint,'expires'=>(int)$certInfo['validTo_time_t'],'valid_now'=>$certInfo['validFrom_time_t']<=time()&&$certInfo['validTo_time_t']>time()];
                if(count($signingCertificates)>10)throw new \InvalidArgumentException('Die Metadaten enthalten zu viele SP-Zertifikate.');
            }
            $signingCertificates=array_values($signingCertificates);usort($signingCertificates,static fn(array $a,array $b):int=>(int)$b['valid_now']<=>(int)$a['valid_now']);
            $certificates=array_values($certificates);usort($certificates,static fn(array $a,array $b):int=>(int)$b['valid_now']<=>(int)$a['valid_now']);
            $logout=[];
            foreach($xp->query('./md:SPSSODescriptor/md:SingleLogoutService',$entity) as $endpoint){
                $binding=['urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect'=>'redirect','urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST'=>'post'][$endpoint->getAttribute('Binding')]??null;
                if($binding===null)continue;
                $logout[$binding]=httpsUrl($endpoint->getAttribute('Location'));
                if($endpoint->hasAttribute('ResponseLocation'))$logout[$binding.'_response']=httpsUrl($endpoint->getAttribute('ResponseLocation'));
            }
            foreach($xp->query('./md:SPSSODescriptor/md:AssertionConsumerService[@Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"]',$entity) as $acs){
                try{$url=httpsUrl($acs->getAttribute('Location'));}catch(\RuntimeException){continue;}
                $services[]=['entity'=>$id,'callback'=>$url,'encryption_certificates'=>array_values($certificates),'signing_certificates'=>$signingCertificates,'single_logout'=>$logout];
            }
        }
        if(!$services||count($services)>30)throw new \InvalidArgumentException('Keine eindeutige Auswahl unterstützter SAML-Dienste mit HTTPS-ACS (HTTP-POST) gefunden.');
        return array_values(array_unique($services,SORT_REGULAR));
    }finally{libxml_clear_errors();libxml_use_internal_errors($old);}
}
