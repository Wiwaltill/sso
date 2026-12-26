<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;

spl_autoload_register(static function(string $class): void {
    $prefix='ReportUri\\Passkeys\\';
    if(str_starts_with($class,$prefix)){
        $relative=substr($class,strlen($prefix));
        if(preg_match('/\A[A-Za-z0-9_\\\\]+\z/',$relative)){
            $file=__DIR__.'/passkeys/src/'.str_replace('\\','/',$relative).'.php';
            if(is_file($file))require_once $file;
        }
    }
});

function initializeMfa(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_mfa(user_id INTEGER PRIMARY KEY, secret TEXT NOT NULL, last_step INTEGER NOT NULL DEFAULT -1)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_passkeys(id TEXT PRIMARY KEY, user_id INTEGER NOT NULL, name TEXT NOT NULL, public_key TEXT NOT NULL, counter INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_passkey_metadata(passkey_id TEXT PRIMARY KEY,user_id INTEGER NOT NULL,device TEXT NOT NULL,browser TEXT NOT NULL,platform TEXT NOT NULL,application TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_recovery_codes(user_id INTEGER NOT NULL, hash TEXT NOT NULL, PRIMARY KEY(user_id,hash))');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_mfa_attempts(user_id INTEGER NOT NULL, window INTEGER NOT NULL, attempts INTEGER NOT NULL, PRIMARY KEY(user_id,window))');
    $db->prepare('DELETE FROM portal_mfa_attempts WHERE window<?')->execute([intdiv(time(),900)-1]);
}

function mfaEnabled(PDO $db,int $id): bool
{
    $s=$db->prepare('SELECT EXISTS(SELECT 1 FROM portal_mfa WHERE user_id=?) OR EXISTS(SELECT 1 FROM portal_passkeys WHERE user_id=?)');$s->execute([$id,$id]);return (bool)$s->fetchColumn();
}

function base32Secret(string $bytes): string
{
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';$result='';
    foreach(unpack('C*',$bytes) as $byte)$bits.=str_pad(decbin($byte),8,'0',STR_PAD_LEFT);
    foreach(str_split($bits,5) as $part)$result.=$alphabet[bindec(str_pad($part,5,'0'))];
    return $result;
}

/** Standard authenticator provisioning URI; never send it to a third-party image service. */
function totpEnrollmentUri(string $secret,string $issuer,string $account): string
{
    if(!preg_match('/\A[A-Z2-7]{32}\z/',$secret))throw new \InvalidArgumentException('Ungültiger Einrichtungsschlüssel.');
    $issuer=mb_strcut(str_replace(':',' – ',trim($issuer)),0,96,'UTF-8');if($issuer==='')$issuer='Produktionsportal';
    return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account).'?'.http_build_query(['secret'=>$secret,'issuer'=>$issuer,'algorithm'=>'SHA1','digits'=>6,'period'=>30],'','&',PHP_QUERY_RFC3986);
}

function totp(string $secret,int $step): string
{
    $bits='';$key='';$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    if(!preg_match('/\A[A-Z2-7]{32}\z/',$secret))throw new \InvalidArgumentException('Ungültiger Authenticator-Schlüssel.');
    foreach(str_split($secret) as $char)$bits.=str_pad(decbin(strpos($alphabet,$char)),5,'0',STR_PAD_LEFT);
    foreach(str_split($bits,8) as $part)if(strlen($part)===8)$key.=chr(bindec($part));
    $hash=hash_hmac('sha1',pack('N2',0,$step),$key,true);$offset=ord($hash[19])&15;
    $number=unpack('N',substr($hash,$offset,4))[1]&0x7fffffff;
    return str_pad((string)($number%1000000),6,'0',STR_PAD_LEFT);
}

function mfaAttempt(PDO $db,int $id): void
{
    $s=$db->prepare('INSERT INTO portal_mfa_attempts VALUES(?,?,1) ON CONFLICT(user_id,window) DO UPDATE SET attempts=attempts+1 RETURNING attempts');
    $s->execute([$id,intdiv(time(),900)]);$count=(int)$s->fetchColumn();$s->closeCursor();
    if($count>10)throw new \DomainException('Zu viele Versuche. Bitte warte 15 Minuten und melde dich erneut an.',429);
}

function verifyMfaCode(PDO $db,int $id,mixed $code): bool
{
    mfaAttempt($db,$id);
    if(!is_string($code)||strlen($code)>80)return false;
    $code=str_replace([' ','-'],'',strtoupper(trim($code)));
    if(preg_match('/\A[0-9A-F]{20}\z/',$code)){
        $s=$db->prepare('DELETE FROM portal_recovery_codes WHERE user_id=? AND hash=?');
        $s->execute([$id,hash('sha256',$code)]);return $s->rowCount()===1;
    }
    if(!preg_match('/\A[0-9]{6}\z/',$code))return false;
    $s=$db->prepare('SELECT secret,last_step FROM portal_mfa WHERE user_id=?');$s->execute([$id]);$factor=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();
    if(!$factor)return false;
    $step=intdiv(time(),30);
    foreach([$step,$step-1,$step+1] as $candidate){
        if($candidate>(int)$factor['last_step'] && hash_equals(totp($factor['secret'],$candidate),$code)){
            $s=$db->prepare('UPDATE portal_mfa SET last_step=? WHERE user_id=? AND last_step<?');
            $s->execute([$candidate,$id,$candidate]);return $s->rowCount()===1;
        }
    }
    return false;
}

function newRecoveryCodes(PDO $db,int $id): array
{
    $ownsTransaction=!$db->inTransaction();
    if($ownsTransaction)$db->beginTransaction();
    try {
        $db->prepare('DELETE FROM portal_recovery_codes WHERE user_id=?')->execute([$id]);
        $s=$db->prepare('INSERT INTO portal_recovery_codes VALUES(?,?)');$codes=[];
        for($i=0;$i<10;$i++){
            $code=strtoupper(bin2hex(random_bytes(10)));$s->execute([$id,hash('sha256',$code)]);
            $codes[]=implode('-',str_split($code,5));
        }
        if($ownsTransaction)$db->commit();return $codes;
    }catch(\Throwable $e){if($ownsTransaction && $db->inTransaction())$db->rollBack();throw $e;}
}

function requireMfaPassword(array $account,mixed $password): void
{
    if(!is_string($password)||strlen($password)>72||str_contains($password,"\0")||!password_verify($password,$account['password']))throw new \DomainException('Bitte bestätige dein aktuelles Passwort.',403);
}

function mfaChanged(PDO $db,array $account): void
{
    revokePortalSessions($db,(int)$account['id'],$_SESSION['portal_session'],true);
    // The current remembered login predates this factor configuration as well.
    $cookie=$_COOKIE[REMEMBER_COOKIE]??null;
    if(validToken($cookie))$db->prepare('DELETE FROM portal_remembered_logins WHERE token_hash=?')->execute([hash('sha256',$cookie)]);
    $db->prepare('UPDATE portal_sessions SET remember_hash=\'\' WHERE id=?')->execute([$_SESSION['portal_session']]);
    foreach(['grants','portal_client_grants'] as $table){
        $exists=$db->prepare('SELECT 1 FROM sqlite_master WHERE type=\'table\' AND name=?');
        $exists->execute([$table]);$present=$exists->fetchColumn();$exists->closeCursor();
        if($present)$db->prepare('DELETE FROM '.$table.' WHERE user_id=?')->execute([$account['id']]);
    }
}

/** Commit factor data, recovery hashes and server-side revocation together. */
function configureMfa(PDO $db,array $account,callable $change): mixed
{
    $db->beginTransaction();
    try{
        $result=$change();mfaChanged($db,$account);$db->commit();
        rememberCookie('',time()-3600);unset($_COOKIE[REMEMBER_COOKIE],$_SESSION['remember_hash']);
        $_SESSION['mfa_verified']=time();return $result;
    }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

function recentMfa(): bool
{
    return is_int($_SESSION['mfa_verified']??null) && $_SESSION['mfa_verified']>time()-300;
}

function passkeyServer(string $url): \ReportUri\Passkeys\WebAuthn
{
    $parts=parse_url(httpsUrl($url));
    return new \ReportUri\Passkeys\WebAuthn('Produktionsportal',strtolower($parts['host']),true);
}

function passkeyDecode(mixed $value): string
{
    if(!is_string($value)||strlen($value)>100000||!preg_match('/\A[A-Za-z0-9_-]+\z/',$value))throw new \InvalidArgumentException('Ungültige Passkey-Antwort.');
    $result=base64_decode(strtr($value,'-_','+/'),true);
    if($result===false)throw new \InvalidArgumentException('Ungültige Passkey-Antwort.');
    return $result;
}

function passkeyOrigin(string $json,string $url): void
{
    $parts=parse_url(httpsUrl($url));$origin='https://'.strtolower($parts['host']).(isset($parts['port'])?':'.$parts['port']:'');
    $data=json_decode($json,true,16,JSON_THROW_ON_ERROR);
    if(($data['origin']??null)!==$origin || (isset($data['crossOrigin'])&&$data['crossOrigin']!==false))throw new \DomainException('Der Passkey gehört nicht zu diesem Portal.',403);
}

function finishPortalLogin(PDO $db,array $account,bool $remember,bool $secondFactor=false): void
{
    if(mfaEnabled($db,(int)$account['id'])&&!$secondFactor)throw new \DomainException('Bitte die zusätzliche Anmeldung bestätigen.',403);
    session_regenerate_id(true);
    unset($_SESSION['mfa_pending'],$_SESSION['passkey_challenge'],$_SESSION['passkey_login'],$_SESSION['saml_logout'],$_SESSION['logout_results'],$_SESSION['totp_setup'],$_SESSION['recovery_codes']);
    $_SESSION['user_id']=(int)$account['id'];$_SESSION['expires']=time()+1800;
    $_SESSION['credential']=hash('sha256',$account['password']);$_SESSION['csrf']=token();
    $_SESSION['mfa_verified']=$secondFactor?time():0;
    if($remember)rememberLogin($db,$account);else forgetRememberedLogin($db);
    registerPortalSession($db,$account,$remember?($_SESSION['remember_hash']??null):null);
}
