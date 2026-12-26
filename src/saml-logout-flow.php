<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;

function beginSamlLogout(PDO $db,int $userId,string $session,?array $origin=null): array
{
    initializeSamlLogout($db);$s=$db->prepare('SELECT p.client_id,p.session_index,c.name,c.api_enabled FROM portal_saml_participants p JOIN portal_clients c ON c.id=p.client_id WHERE p.portal_session=? AND p.user_id=? AND p.expires>?');$s->execute([$session,$userId,time()]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);$s->closeCursor();
    $queue=[];$results=[];
    foreach($rows as $row){
        if(($origin['client']??null)===$row['client_id'])continue;
        $service=samlLogoutService($db,$row['client_id']);
        if(!$service||empty($service['endpoints']['redirect'])&&empty($service['endpoints']['post'])){
            if(empty($row['api_enabled']))$results[$row['client_id']]=['name'=>$row['name'],'ok'=>false,'message'=>'Keine zentrale SAML-Abmeldung eingerichtet.'];
            continue;
        }
        if(!isset($queue[$row['client_id']]))$queue[$row['client_id']]=['service'=>$service,'subject'=>(string)$userId,'indexes'=>[]];
        $queue[$row['client_id']]['indexes'][]=$row['session_index'];
    }
    return ['expires'=>time()+600,'queue'=>array_values($queue),'pending'=>null,'results'=>array_values($results),'origin'=>$origin];
}

function nextSamlLogout(PDO $db,string $issuer): ?array
{
    $flow=&$_SESSION['saml_logout'];
    if(!is_array($flow)||($flow['expires']??0)<=time())return null;
    if($flow['pending']!==null)return $flow['pending']+['auto'=>false];
    if(!$flow['queue'])return null;
    $entry=array_shift($flow['queue']);$request=samlLogoutRequest($db,$issuer,$entry['service'],$entry['subject'],$entry['indexes']);$relay=token();$request->setRelayState($relay);
    $post=empty($entry['service']['endpoints']['redirect']);
    $entry+=['id'=>$request->getId(),'relay'=>$relay,'expires'=>time()+120,'post'=>$post,'url'=>$post?$request->getDestination():(new \SAML2\HTTPRedirect())->getRedirectURL($request),'xml'=>$post?base64_encode($request->toSignedXML()->ownerDocument->saveXML()):null];
    $flow['pending']=$entry;return $entry+['auto'=>true];
}

function finishSamlLogout(array $flow, PDO $db,string $issuer): never
{
    unset($_SESSION['saml_logout']);$_SESSION['logout_results']=$flow['results']??[];
    if(!empty($flow['origin'])){
        samlBoot();
        $origin=$flow['origin'];$response=new \SAML2\LogoutResponse();$idp=new \SAML2\XML\saml\Issuer();$idp->setValue($issuer);$response->setIssuer($idp);$response->setInResponseTo($origin['id']);$response->setDestination($origin['url']);$response->setRelayState($origin['relay']);
        $failed=array_filter($flow['results'],static fn($r)=>!$r['ok']);$response->setStatus(['Code'=>\SAML2\Constants::STATUS_SUCCESS]+($failed?['SubCode'=>\SAML2\Constants::STATUS_PARTIAL_LOGOUT]:[]));samlSignLogoutMessage($db,$response);
        if(!$origin['post']){header('Location: '.(new \SAML2\HTTPRedirect())->getRedirectURL($response),true,303);exit;}
        samlLogoutPostPage($origin['url'],'SAMLResponse',base64_encode($response->toSignedXML()->ownerDocument->saveXML()),$origin['relay']);
    }
    header('Location: '.withQuery($issuer,['page'=>'logout']),true,303);exit;
}

function handleSamlLogout(PDO $db,string $issuer,?array $user,array $design,bool $hasLogo,string $nonce): never
{
    $kind=$_GET['saml']??'';
    if($kind==='slo'){
        $message=samlReadLogoutMessage($issuer);
        if($message instanceof \SAML2\LogoutResponse){
            $pending=$_SESSION['saml_logout']['pending']??null;
            if(!$pending)throw new \DomainException('Kein offener Abmeldevorgang.',400);
            $ok=samlValidateLogoutResponse($message,$pending,$_REQUEST['RelayState']??null,$issuer);
            $_SESSION['saml_logout']['results'][]=['name'=>$pending['service']['name'],'ok'=>$ok,'message'=>$ok?'Abmeldung bestätigt.':'Der Dienst hat die Abmeldung nicht bestätigt.'];$_SESSION['saml_logout']['pending']=null;
            header('Location: '.withQuery($issuer,['saml'=>'logout']),true,303);exit;
        }
        $entity=$message->getIssuer()?->getValue();$s=$db->prepare('SELECT id FROM portal_clients WHERE saml_entity_id=?');$s->execute([$entity]);$client=$s->fetchColumn();$s->closeCursor();$service=$client?samlLogoutService($db,$client):null;
        if(!$service)throw new \DomainException('Der SAML-Dienst ist nicht für zentrale Abmeldung registriert.',403);
        samlVerifyLogoutSignature($message,$service,true);
        $subject=$message->getNameId()?->getValue();if(!is_string($subject)||!preg_match('/\A[1-9][0-9]{0,18}\z/',$subject))throw new \DomainException('Ungültige SAML-Kennung.',400);
        if($user&&(string)$user['id']!==$subject)throw new \DomainException('Diese Abmeldung gehört zu einem anderen Konto.',403);
        $indexes=$message->getSessionIndexes();if(!$indexes||count($indexes)>100)throw new \DomainException('Für die Abmeldung fehlt die SAML-Sitzung.',400);
        $sessions=[];foreach($indexes as $index){$s=$db->prepare('SELECT portal_session FROM portal_saml_participants WHERE client_id=? AND user_id=? AND session_index=? AND expires>?');$s->execute([$client,$subject,$index,time()]);$value=$s->fetchColumn();$s->closeCursor();if($value)$sessions[]=$value;}
        $sessions=array_values(array_unique($sessions));if(!$sessions)throw new \DomainException('Die SAML-Sitzung ist nicht mehr bekannt.',400);
        if($user&&isset($_SESSION['portal_session'])&&!in_array($_SESSION['portal_session'],$sessions,true))throw new \DomainException('Diese Abmeldung gehört zu einer anderen Sitzung.',403);
        $post=($_SERVER['REQUEST_METHOD']??'')==='POST';$binding=$post?'post':'redirect';$url=$service['endpoints'][$binding.'_response']??$service['endpoints'][$binding]??null;if(!$url)throw new \DomainException('Keine passende SAML-Abmeldeantwortadresse.',400);
        $relay=$_REQUEST['RelayState']??'';if(!is_string($relay)||strlen($relay)>2048)throw new \DomainException('Ungültiger RelayState.',400);
        $seen=$db->prepare('INSERT INTO portal_saml_logout_seen VALUES(?,?) ON CONFLICT(id) DO NOTHING');$seen->execute([hash('sha256',$client."\0".$message->getId()),time()+600]);if($seen->rowCount()!==1)throw new \DomainException('Die Abmeldeanfrage wurde bereits verwendet.',400);
        $origin=['client'=>$client,'id'=>$message->getId(),'url'=>$url,'relay'=>$relay,'post'=>$post];$flow=beginSamlLogout($db,(int)$subject,$sessions[0],$origin);
        foreach($sessions as $session)revokePortalSessions($db,(int)$subject,$session);
        forgetRememberedLogin($db);$_SESSION=['signed_out'=>true,'csrf'=>token(),'saml_logout'=>$flow];session_regenerate_id(true);
        header('Location: '.withQuery($issuer,['saml'=>'logout']),true,303);exit;
    }
    $flow=$_SESSION['saml_logout']??null;
    if(!is_array($flow)){header('Location: '.withQuery($issuer,['page'=>'logout']),true,303);exit;}
    if(($flow['expires']??0)<=time()){
        foreach(array_merge($flow['pending']?[$flow['pending']]:[],$flow['queue']) as $entry)$flow['results'][]=['name'=>$entry['service']['name'],'ok'=>false,'message'=>'Keine Bestätigung erhalten; die Dienstsitzung kann noch bestehen.'];
        finishSamlLogout($flow,$db,$issuer);
    }
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        if(($_POST['action']??'')!=='saml_logout_skip'||!validToken($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])||!is_string($_POST['relay']??null)||!hash_equals($flow['pending']['relay']??'',$_POST['relay']))throw new \DomainException('Bitte die Abmeldung neu laden.',403);
        $_SESSION['saml_logout']['results'][]=['name'=>$flow['pending']['service']['name'],'ok'=>false,'message'=>'Abmeldung übersprungen; die Dienstsitzung kann noch bestehen.'];$_SESSION['saml_logout']['pending']=null;
    }
    $pending=nextSamlLogout($db,$issuer);
    if(!$pending)finishSamlLogout($_SESSION['saml_logout'],$db,$issuer);
    require_once __DIR__.'/saml-view.php';header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');
    if($pending['post'])header('Content-Security-Policy: '.str_replace('form-action ',"form-action 'self' ",samlPostPolicy($pending['url'],$nonce)));
    echo portalLogoutPage(false,$nonce,$design,$hasLogo,$_SESSION['csrf'],['progress'=>$pending+['return_url'=>withQuery($issuer,['saml'=>'logout'])]]);exit;
}

/** Restore Lax cookies via a same-origin POST; never replace the portal cookie on the cross-site POST. */
function samlLogoutPostPage(string $url,string $field,string $value,string $relay,bool $bridge=false): never
{
    $nonce=base64_encode(random_bytes(24));$e=static fn($v)=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; form-action ".($bridge?"'self'":parse_url($url,PHP_URL_SCHEME).'://'.parse_url($url,PHP_URL_HOST).(parse_url($url,PHP_URL_PORT)?':'.parse_url($url,PHP_URL_PORT):''))."; base-uri 'none'; frame-ancestors 'none'");
    header('Cache-Control: no-store');header('Referrer-Policy: '.($bridge?'same-origin':'no-referrer'));header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Abmeldung fortsetzen</title><link rel="stylesheet" href="assets/bootstrap/bootstrap.min.css"><body class="bg-body-tertiary"><main class="container py-5"><section class="card card-body"><h1 class="h4">Abmeldung fortsetzen</h1><p>Die Abmeldung wird automatisch fortgesetzt.</p><form method="post" action="'.$e($url).'" data-slo-post data-slo-auto="1"><input type="hidden" name="'.$e($field).'" value="'.$e($value).'"><input type="hidden" name="RelayState" value="'.$e($relay).'">'.($bridge?'<input type="hidden" name="portal_slo_bridge" value="1">':'').'<button class="btn btn-primary">Weiter</button></form></section></main><script src="saml-logout.js" defer></script></body></html>';exit;
}
