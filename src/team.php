<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;
use InvalidArgumentException;

// Called inside the account transaction so role, profile and tool access change together.
function saveAccountRole(PDO $db, int $id, bool $admin, bool $active, int $actor): void
{
    initializeTeam($db);
    $deleted=$db->prepare('SELECT 1 FROM portal_deleted_accounts WHERE user_id=?');$deleted->execute([$id]);$isDeleted=$deleted->fetchColumn();$deleted->closeCursor();
    if ($isDeleted) throw new InvalidArgumentException('Dieses Konto wurde gelöscht.');
    if ($id === $actor && (!$admin || !$active)) throw new InvalidArgumentException('Dein eigenes Administratorkonto muss aktiv und Administrator bleiben.');
    $stmt=$db->prepare('SELECT admin,active FROM users WHERE id=?');$stmt->execute([$id]);$old=$stmt->fetch(PDO::FETCH_ASSOC);$stmt->closeCursor();
    if (!$old) throw new InvalidArgumentException('Konto nicht gefunden.');
    if ($old['admin'] && $old['active'] && (!$admin || !$active)
        && (int)$db->query('SELECT COUNT(*) FROM users WHERE admin=1 AND active=1')->fetchColumn() <= 1) {
        throw new InvalidArgumentException('Mindestens ein aktiver Administrator muss erhalten bleiben.');
    }
    $db->prepare('UPDATE users SET admin=?,active=? WHERE id=?')->execute([(int)$admin,(int)$active,$id]);
}
function saveAccountTools(PDO $db, int $id, mixed $tools): void
{
    if (!is_array($tools) || count($tools)>500) throw new InvalidArgumentException('Bitte die Dienstfreigaben prüfen.');
    $known=$db->query('SELECT id FROM portal_clients')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tools as $tool) if (!is_string($tool) || !in_array($tool,$known,true)) throw new InvalidArgumentException('Ein ausgewählter Dienst ist nicht mehr verfügbar. Bitte die Seite aktualisieren.');
    $db->prepare('DELETE FROM portal_client_users WHERE user_id=?')->execute([$id]);
    $stmt=$db->prepare('INSERT INTO portal_client_users (client_id,user_id) VALUES (?,?)');
    foreach (array_unique($tools) as $tool) $stmt->execute([$tool,$id]);
    $db->prepare('DELETE FROM portal_client_roles WHERE user_id=? AND NOT EXISTS (SELECT 1 FROM portal_client_users a WHERE a.client_id=portal_client_roles.client_id AND a.user_id=portal_client_roles.user_id)')->execute([$id]);
}

function initializeTeam(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_deleted_accounts (user_id INTEGER PRIMARY KEY)');
}
function deleteTeamAccount(PDO $db, int $id, int $actor): void
{
    initializeTeam($db);
    if ($id === $actor) throw new InvalidArgumentException('Dein eigenes Konto kannst du nicht löschen.');
    $db->exec('BEGIN IMMEDIATE');
    try {
        $stmt=$db->prepare('SELECT admin,active FROM users WHERE id=? AND NOT EXISTS (SELECT 1 FROM portal_deleted_accounts WHERE user_id=users.id)');
        $stmt->execute([$id]); $account=$stmt->fetch(PDO::FETCH_ASSOC); $stmt->closeCursor();
        if (!$account) throw new InvalidArgumentException('Konto nicht gefunden oder bereits gelöscht.');
        if ($account['admin'] && $account['active'] && (int)$db->query('SELECT COUNT(*) FROM users WHERE admin=1 AND active=1')->fetchColumn() <= 1) throw new InvalidArgumentException('Der letzte aktive Administrator kann nicht gelöscht werden.');
        foreach (['portal_service_codes','portal_service_tickets','portal_saml_participants','portal_passkey_metadata','portal_mfa_attempts','portal_sessions','portal_mfa','portal_passkeys','portal_recovery_codes','portal_saml_confirmations','portal_profiles','portal_account_emails','portal_password_links','portal_remembered_logins','portal_client_users','portal_client_roles','portal_service_users','portal_client_grants','grants'] as $table) {
            $stmt=$db->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");$stmt->execute([$table]);$exists=$stmt->fetchColumn();$stmt->closeCursor();
            if ($exists) $db->prepare("DELETE FROM $table WHERE user_id=?")->execute([$id]);
        }
        // Retain an anonymous, inactive row so a portal identity is never reused by SQLite.
        $db->prepare('UPDATE users SET username=?,password=?,admin=0,active=0,stromplaner=0,"production-cloud"=0 WHERE id=?')
            ->execute(['deleted-'.bin2hex(random_bytes(16)),password_hash(bin2hex(random_bytes(32)),PASSWORD_BCRYPT),$id]);
        $db->prepare('INSERT INTO portal_deleted_accounts VALUES (?)')->execute([$id]);
        $db->exec('COMMIT');
    } catch (\Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
}
