<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;
use InvalidArgumentException;

// Called inside the account transaction so role, profile and tool access change together.
function saveAccountRole(PDO $db, int $id, bool $admin, bool $active, int $actor): void
{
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
}
