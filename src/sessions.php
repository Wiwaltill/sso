<?php
declare(strict_types=1);
namespace ProductionPortal;

use PDO;

function initializeSessions(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_sessions (
        id TEXT PRIMARY KEY, user_id INTEGER NOT NULL, credential TEXT NOT NULL,
        created INTEGER NOT NULL, seen INTEGER NOT NULL, expires INTEGER NOT NULL,
        device TEXT NOT NULL, browser TEXT NOT NULL, platform TEXT NOT NULL,
        remember_hash TEXT NOT NULL DEFAULT \'\'
    )');
    $db->exec('CREATE INDEX IF NOT EXISTS portal_sessions_user ON portal_sessions(user_id)');
    // Keep expired records while their remembered login is still valid.
    $db->prepare('DELETE FROM portal_sessions WHERE expires <= ? AND NOT EXISTS
        (SELECT 1 FROM portal_remembered_logins r WHERE r.token_hash=remember_hash AND r.expires>?)')
        ->execute([time(),time()]);
}

function sessionDevice(string $agent): array
{
    $agent=substr($agent,0,1024);
    $device=preg_match('/iPad|Tablet/i',$agent)?'Tablet':(preg_match('/Mobile|Android|iPhone/i',$agent)?'Smartphone':'Computer');
    $browser=match(true){str_contains($agent,'Edg/')=>'Edge',str_contains($agent,'Firefox/')=>'Firefox',str_contains($agent,'Chrome/')=>'Chrome',str_contains($agent,'Safari/')=>'Safari',default=>'Unbekannter Browser'};
    $platform=match(true){preg_match('/iPhone|iPad/',$agent)===1=>'iOS / iPadOS',str_contains($agent,'Android')=>'Android',str_contains($agent,'Windows')=>'Windows',str_contains($agent,'Macintosh')=>'macOS',str_contains($agent,'Linux')=>'Linux',default=>'Unbekanntes Betriebssystem'};
    return [$device,$browser,$platform];
}

function registerPortalSession(PDO $db,array $account,?string $rememberHash=null): void
{
    $id=token();
    [$device,$browser,$platform]=sessionDevice($_SERVER['HTTP_USER_AGENT']??'');
    $db->prepare('INSERT INTO portal_sessions VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([
        $id,$account['id'],hash('sha256',$account['password']),time(),time(),$_SESSION['expires'],
        $device,$browser,$platform,$rememberHash??''
    ]);
    $_SESSION['portal_session']=$id;
}

function validPortalSession(PDO $db,array $account,bool $migrate=true): bool
{
    $id=$_SESSION['portal_session']??null;
    if($id===null && $migrate){
        if(function_exists(__NAMESPACE__.'\\mfaEnabled') && mfaEnabled($db,(int)$account['id']) && empty($_SESSION['mfa_verified']))return false;
        $cookie=$_COOKIE[REMEMBER_COOKIE]??null;
        registerPortalSession($db,$account,validToken($cookie)?hash('sha256',$cookie):null);
        return true;
    }
    if(!validToken($id))return false;
    $stmt=$db->prepare('SELECT credential FROM portal_sessions WHERE id=? AND user_id=? AND expires>?');
    $stmt->execute([$id,$account['id'],time()]);$credential=$stmt->fetchColumn();$stmt->closeCursor();
    if(!is_string($credential)||!hash_equals($credential,hash('sha256',$account['password'])))return false;
    $db->prepare('UPDATE portal_sessions SET seen=? WHERE id=? AND seen<?')->execute([time(),$id,time()-60]);
    return true;
}

function restorePortalSession(PDO $db,array $account): void
{
    $cookie=$_COOKIE[REMEMBER_COOKIE]??null;
    $hash=validToken($cookie)?hash('sha256',$cookie):'';
    $stmt=$db->prepare('SELECT id FROM portal_sessions WHERE user_id=? AND remember_hash=?');
    $stmt->execute([$account['id'],$hash]);$id=$stmt->fetchColumn();$stmt->closeCursor();
    if($id){
        $_SESSION['portal_session']=$id;
        $db->prepare('UPDATE portal_sessions SET expires=?,seen=? WHERE id=?')->execute([$_SESSION['expires'],time(),$id]);
    }else registerPortalSession($db,$account,$hash);
}

function revokePortalSessions(PDO $db,int $userId,string $id,bool $others=false): void
{
    if(!validToken($id))throw new \InvalidArgumentException('Ungültige Sitzung.');
    $condition=$others?'id<>?':'id=?';
    $ownsTransaction=!$db->inTransaction();
    if($ownsTransaction)$db->beginTransaction();
    try{
        $db->prepare("DELETE FROM portal_remembered_logins WHERE user_id=? AND token_hash IN
            (SELECT remember_hash FROM portal_sessions WHERE user_id=? AND $condition)")
            ->execute([$userId,$userId,$id]);
        if($others){
            // Legacy remembered logins without an associated device are also revoked.
            $db->prepare('DELETE FROM portal_remembered_logins WHERE user_id=? AND token_hash NOT IN
                (SELECT remember_hash FROM portal_sessions WHERE user_id=? AND id=?)')->execute([$userId,$userId,$id]);
        }
        foreach(['portal_service_codes','portal_service_tickets','portal_saml_participants'] as $table){
            $present=$db->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");$present->execute([$table]);$exists=$present->fetchColumn();$present->closeCursor();
            if($exists)$db->prepare("DELETE FROM $table WHERE user_id=? AND portal_session IN (SELECT id FROM portal_sessions WHERE user_id=? AND $condition)")->execute([$userId,$userId,$id]);
        }
        $db->prepare("DELETE FROM portal_sessions WHERE user_id=? AND $condition")->execute([$userId,$id]);
        if($ownsTransaction)$db->commit();
    }catch(\Throwable $e){if($ownsTransaction && $db->inTransaction())$db->rollBack();throw $e;}
}

function ownPortalSessions(PDO $db,int $userId): array
{
    $stmt=$db->prepare('SELECT * FROM portal_sessions WHERE user_id=? AND credential=(SELECT credential FROM portal_sessions WHERE id=?)
        AND (expires>? OR EXISTS(SELECT 1 FROM portal_remembered_logins r WHERE r.token_hash=remember_hash AND r.expires>?)) ORDER BY created DESC');
    $stmt->execute([$userId,$_SESSION['portal_session']??'',time(),time()]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
