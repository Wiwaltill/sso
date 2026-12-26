<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;

/** Private backend state; service tickets keep their existing wire format. */
function initializeServiceSessions(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_service_codes(code TEXT PRIMARY KEY,client_id TEXT NOT NULL,user_id INTEGER NOT NULL,portal_session TEXT NOT NULL,expires INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_service_tickets(ticket_hash TEXT PRIMARY KEY,client_id TEXT NOT NULL,user_id INTEGER NOT NULL,portal_session TEXT NOT NULL,expires INTEGER NOT NULL,credential TEXT NOT NULL,key_hash TEXT NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS portal_service_tickets_session ON portal_service_tickets(portal_session)');
    $db->exec('CREATE INDEX IF NOT EXISTS portal_service_tickets_expiry ON portal_service_tickets(expires)');
    $db->exec('CREATE INDEX IF NOT EXISTS portal_service_codes_expiry ON portal_service_codes(expires)');
    $db->prepare('DELETE FROM portal_service_codes WHERE expires<=?')->execute([time()]);
    $db->prepare('DELETE FROM portal_service_tickets WHERE expires<=?')->execute([time()]);
}

function bindServiceCode(PDO $db,string $code,string $client,int $userId): void
{
    initializeServiceSessions($db);
    $session=$_SESSION['portal_session']??null;
    if(!validToken($session))return;
    $db->prepare('INSERT INTO portal_service_codes VALUES(?,?,?,?,?)')->execute([hash('sha256',$code),$client,$userId,$session,time()+60]);
}

function serviceCodeSession(PDO $db,string $code,string $client): ?string
{
    initializeServiceSessions($db);
    $s=$db->prepare('SELECT portal_session FROM portal_service_codes WHERE code=? AND client_id=? AND expires>?');
    $s->execute([hash('sha256',$code),$client,time()]);$value=$s->fetchColumn();$s->closeCursor();
    return is_string($value)?$value:null;
}

function servicePortalSessionActive(PDO $db,string $session,int $userId,string $credential): bool
{
    $s=$db->prepare('SELECT 1 FROM portal_sessions p WHERE p.id=? AND p.user_id=? AND p.credential=? AND
        (p.expires>? OR EXISTS(SELECT 1 FROM portal_remembered_logins r WHERE r.token_hash=p.remember_hash AND r.user_id=p.user_id AND r.expires>?))');
    $s->execute([$session,$userId,$credential,time(),time()]);$ok=(bool)$s->fetchColumn();$s->closeCursor();return $ok;
}

function issueServiceTicket(PDO $db,string $client,string $keyHash,array $account,string $session,int $expires): string
{
    initializeServiceSessions($db);
    $credential=hash('sha256',$account['password']);
    if(!servicePortalSessionActive($db,$session,(int)$account['id'],$credential))throw new \DomainException('Die Portalsitzung wurde beendet. Bitte erneut anmelden.',403);
    $ticket=$expires.'.'.token();
    $db->prepare('INSERT INTO portal_service_tickets VALUES(?,?,?,?,?,?,?)')->execute([hash('sha256',$ticket),$client,$account['id'],$session,$expires,$credential,$keyHash]);
    return $ticket;
}

function validServiceTicket(PDO $db,string $client,string $keyHash,array $account,string $ticket): bool
{
    initializeServiceSessions($db);
    $s=$db->prepare('SELECT portal_session,credential FROM portal_service_tickets WHERE ticket_hash=? AND client_id=? AND user_id=? AND key_hash=? AND expires>?');
    $s->execute([hash('sha256',$ticket),$client,$account['id'],$keyHash,time()]);$row=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();
    return $row&&hash_equals(hash('sha256',$account['password']),$row['credential'])&&servicePortalSessionActive($db,$row['portal_session'],(int)$account['id'],$row['credential']);
}
