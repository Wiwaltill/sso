<?php
declare(strict_types=1);
use function ProductionPortal\loginReturnTarget;

if($user)throw new DomainException('Du bist bereits angemeldet.',400);
$window=intdiv(time(),900);
$db->prepare('DELETE FROM login_attempts WHERE window<?')->execute([$window-1]);
$stmt=$db->prepare('INSERT INTO login_attempts VALUES(?,?,1) ON CONFLICT(address,window) DO UPDATE SET attempts=attempts+1 RETURNING attempts');
$stmt->execute(['passkey:'.($_SERVER['REMOTE_ADDR']??''),$window]);$attempts=$stmt->fetchColumn();$stmt->closeCursor();
if($attempts>30)throw new DomainException('Zu viele Anmeldeversuche. Bitte versuche es später erneut.',429);
if($action==='passkey_login_options'){
    $server=ProductionPortal\passkeyServer($config['portal_url']);
    $options=$server->getGetArgs([],60,true,true,true,true,true,true);
    unset($_SESSION['mfa_pending'],$_SESSION['passkey_challenge']);
    $_SESSION['passkey_login']=['challenge'=>$server->getChallenge()->getBinaryString(),'expires'=>time()+120,'remember'=>($_POST['remember']??'')==='1','return_to'=>loginReturnTarget($_POST['return_to']??null)];
    asyncReply(200,['options'=>$options,'register'=>false,'csrf'=>$_SESSION['csrf']]);
}
$challenge=$_SESSION['passkey_login']??null;unset($_SESSION['passkey_login']);
if(!$challenge||$challenge['expires']<=time())throw new DomainException('Bitte die Passkey-Anmeldung erneut starten.',400);
$id=bin2hex(ProductionPortal\passkeyDecode($_POST['rawId']??null));
$stmt=$db->prepare('SELECT * FROM portal_passkeys WHERE id=?');$stmt->execute([$id]);$key=$stmt->fetch(PDO::FETCH_ASSOC);$stmt->closeCursor();
$account=$key?ProductionPortal\portalUser($db,(int)$key['user_id']):null;
if(!$account)throw new DomainException('Der Passkey konnte nicht bestätigt werden.',403);
$handle=ProductionPortal\passkeyDecode($_POST['userHandle']??null);
if(!hash_equals(hash('sha256','portal-user-'.$account['id'],true),$handle))throw new DomainException('Der Passkey konnte nicht bestätigt werden.',403);
$client=ProductionPortal\passkeyDecode($_POST['clientDataJSON']??null);
ProductionPortal\passkeyOrigin($client,$config['portal_url']);
try{
    $server=ProductionPortal\passkeyServer($config['portal_url']);
    $server->processGet($client,ProductionPortal\passkeyDecode($_POST['authenticatorData']??null),ProductionPortal\passkeyDecode($_POST['signature']??null),$key['public_key'],$challenge['challenge'],(int)$key['counter'],true,true);
}catch(ReportUri\Passkeys\WebAuthnException){throw new DomainException('Der Passkey konnte nicht bestätigt werden.',403);}
$stmt=$db->prepare('UPDATE portal_passkeys SET counter=? WHERE id=? AND user_id=? AND counter=?');
$stmt->execute([(int)$server->getSignatureCounter(),$id,$account['id'],$key['counter']]);
if($stmt->rowCount()!==1)throw new DomainException('Bitte die Passkey-Anmeldung erneut starten.',403);
$destination=$challenge['return_to'];
ProductionPortal\finishPortalLogin($db,$account,(bool)$challenge['remember'],true);
