<?php
declare(strict_types=1);
use function ProductionPortal\{portalUser,loginReturnTarget};

$destination='index.php?page=profile';
$factorAccount=$user;
if(!$factorAccount){
    $pending=$_SESSION['mfa_pending']??null;
    $factorAccount=is_array($pending)&&($pending['expires']??0)>time()?portalUser($db,(int)$pending['id']):null;
    if(!$factorAccount||!hash_equals($pending['credential'],hash('sha256',$factorAccount['password'])))throw new DomainException('Bitte melde dich erneut an.',401);
}
$factorId=(int)$factorAccount['id'];
if($action==='mfa_cancel'){
    unset($_SESSION['mfa_pending'],$_SESSION['passkey_challenge'],$_SESSION['passkey_login']);$destination='index.php';
}elseif($action==='mfa_verify' && !$user){
    if(!ProductionPortal\verifyMfaCode($db,$factorId,$_POST['code']??null))throw new DomainException('Der Code ist ungültig oder wurde bereits verwendet.',401);
    $destination=loginReturnTarget($pending['return_to']);
    ProductionPortal\finishPortalLogin($db,$factorAccount,(bool)$pending['remember'],true);
}elseif($action==='mfa_setup' && $user){
    ProductionPortal\mfaAttempt($db,$factorId);
    ProductionPortal\requireMfaPassword($user,$_POST['password']??null);
    if($db->query('SELECT COUNT(*) FROM portal_mfa WHERE user_id='.$factorId)->fetchColumn())throw new DomainException('Authenticator ist bereits eingerichtet.',400);
    $_SESSION['totp_setup']=['secret'=>ProductionPortal\base32Secret(random_bytes(20)),'expires'=>time()+600,'credential'=>hash('sha256',$user['password'])];
    $_SESSION['notice']='Scanne den QR-Code mit deiner Authenticator-App und bestätige den ersten Code.';
}elseif($action==='mfa_activate' && $user){
    ProductionPortal\mfaAttempt($db,$factorId);
    $setup=$_SESSION['totp_setup']??null;$code=$_POST['code']??null;
    if(!$setup||$setup['expires']<=time()||!hash_equals($setup['credential'],hash('sha256',$user['password'])))throw new DomainException('Bitte starte die Einrichtung erneut.',400);
    if(!is_string($code)||!preg_match('/\A[0-9]{6}\z/',$code)||!hash_equals(ProductionPortal\totp($setup['secret'],intdiv(time(),30)),$code))throw new DomainException('Bitte den aktuellen sechsstelligen Code eingeben.',400);
    $codes=ProductionPortal\configureMfa($db,$user,static function()use($db,$factorId,$setup){
        $db->prepare('INSERT INTO portal_mfa VALUES(?,?,?)')->execute([$factorId,$setup['secret'],intdiv(time(),30)]);
        return ProductionPortal\newRecoveryCodes($db,$factorId);
    });
    unset($_SESSION['totp_setup']);$_SESSION['recovery_codes']=$codes;
    $_SESSION['notice']='Authenticator aktiviert. Bewahre die Wiederherstellungscodes sicher auf.';
}elseif(in_array($action,['mfa_disable','mfa_recovery','passkey_delete'],true) && $user){
    ProductionPortal\mfaAttempt($db,$factorId);
    ProductionPortal\requireMfaPassword($user,$_POST['password']??null);
    $codes=ProductionPortal\configureMfa($db,$user,static function()use($db,$factorId,$action){
        if($action==='mfa_recovery')return ProductionPortal\newRecoveryCodes($db,$factorId);
        if($action==='mfa_disable')$db->prepare('DELETE FROM portal_mfa WHERE user_id=?')->execute([$factorId]);
        else { $db->prepare('DELETE FROM portal_passkey_metadata WHERE passkey_id=? AND user_id=?')->execute([$_POST['key_id']??'',$factorId]);$db->prepare('DELETE FROM portal_passkeys WHERE id=? AND user_id=?')->execute([$_POST['key_id']??'',$factorId]); }
        if(!ProductionPortal\mfaEnabled($db,$factorId))$db->prepare('DELETE FROM portal_recovery_codes WHERE user_id=?')->execute([$factorId]);
        return null;
    });
    if(is_array($codes))$_SESSION['recovery_codes']=$codes;
    $_SESSION['notice']=match($action){'mfa_recovery'=>'Neue Wiederherstellungscodes erstellt. Bisherige Codes sind ungültig.','mfa_disable'=>'Authenticator entfernt.',default=>'Passkey entfernt.'};
}elseif($action==='passkey_options'){
    if(!$user||($_POST['register']??'')!=='1')throw new DomainException('Passkeys werden direkt auf der Anmeldeseite verwendet.',400);
    ProductionPortal\mfaAttempt($db,$factorId);
    ProductionPortal\requireMfaPassword($user,$_POST['password']??null);
    $s=$db->prepare('SELECT id FROM portal_passkeys WHERE user_id=?');$s->execute([$factorId]);$ids=array_map('hex2bin',$s->fetchAll(PDO::FETCH_COLUMN));
    if(count($ids)>=10)throw new DomainException('Höchstens zehn Passkeys pro Konto.',400);
    $server=ProductionPortal\passkeyServer($config['portal_url']);
    $args=$server->getCreateArgs(hash('sha256','portal-user-'.$factorId,true),$user['username'],profileName($user),60,true,true,null,$ids);
    $_SESSION['passkey_challenge']=['challenge'=>$server->getChallenge()->getBinaryString(),'expires'=>time()+120,'id'=>$factorId,'register'=>true,'credential'=>hash('sha256',$factorAccount['password'])];
    asyncReply(200,['options'=>$args,'register'=>true,'csrf'=>$_SESSION['csrf']]);
}elseif($action==='passkey_verify'){
    $challenge=$_SESSION['passkey_challenge']??null;unset($_SESSION['passkey_challenge']);
    if(!$user||!$challenge||($challenge['register']??null)!==true||$challenge['expires']<=time()||$challenge['id']!==$factorId||!hash_equals($challenge['credential'],hash('sha256',$factorAccount['password'])))throw new DomainException('Bitte die Passkey-Einrichtung erneut starten.',400);
    $client=ProductionPortal\passkeyDecode($_POST['clientDataJSON']??null);
    ProductionPortal\passkeyOrigin($client,$config['portal_url']);
    $server=ProductionPortal\passkeyServer($config['portal_url']);
    if($challenge['register'] && $user){
        $data=$server->processCreate($client,ProductionPortal\passkeyDecode($_POST['attestationObject']??null),$challenge['challenge'],true,true);
        $name=is_string($_POST['key_name']??null)?trim($_POST['key_name']):'';
        $codes=ProductionPortal\configureMfa($db,$user,static function()use($db,$data,$factorId,$name){
            $db->prepare('INSERT INTO portal_passkeys VALUES(?,?,?,?,?,?)')->execute([bin2hex($data->credentialId),$factorId,substr($name?:'Passkey',0,80),$data->credentialPublicKey,(int)$data->signatureCounter,time()]);
            [$device,$browser,$platform]=ProductionPortal\sessionDevice($_SERVER['HTTP_USER_AGENT']??'');
            $db->prepare('INSERT INTO portal_passkey_metadata VALUES(?,?,?,?,?,?)')->execute([bin2hex($data->credentialId),$factorId,$device,$browser,$platform,'Produktionsportal']);
            return !$db->query('SELECT COUNT(*) FROM portal_recovery_codes WHERE user_id='.$factorId)->fetchColumn()?ProductionPortal\newRecoveryCodes($db,$factorId):null;
        });
        if(is_array($codes))$_SESSION['recovery_codes']=$codes;
        $_SESSION['notice']='Passkey hinzugefügt.';
    }
}else throw new DomainException('Ungültige Sicherheitsaktion.',400);
