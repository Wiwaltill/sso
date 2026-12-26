<?php
declare(strict_types=1);

namespace ProductionPortal;

use InvalidArgumentException;
use PDO;
require_once __DIR__.'/notifications.php';
require_once __DIR__.'/service-pairing.php';
require_once __DIR__.'/service-roles.php';
require_once __DIR__.'/saml-encryption.php';
require_once __DIR__.'/saml-consent.php';
require_once __DIR__.'/service-sessions.php';

function initializeConnectedServices(PDO $db): void
{
    initializeSamlConsent($db);
    $db->exec('CREATE TABLE IF NOT EXISTS portal_clients (
        id TEXT PRIMARY KEY NOT NULL, secret_hash TEXT NOT NULL, name TEXT NOT NULL,
        description TEXT NOT NULL, url TEXT NOT NULL, callback TEXT NOT NULL, icon TEXT NOT NULL
    )');
    $columns=$db->query('PRAGMA table_info(portal_clients)')->fetchAll(PDO::FETCH_COLUMN,1);
    if(!in_array('require_admin',$columns,true))$db->exec('ALTER TABLE portal_clients ADD COLUMN require_admin INTEGER NOT NULL DEFAULT 0');
    if(!in_array('launch_uri',$columns,true))$db->exec('ALTER TABLE portal_clients ADD COLUMN launch_uri TEXT');
    if(!in_array('application_id',$columns,true))$db->exec('ALTER TABLE portal_clients ADD COLUMN application_id TEXT');
    if(!in_array('saml_entity_id',$columns,true))$db->exec('ALTER TABLE portal_clients ADD COLUMN saml_entity_id TEXT');
    initializeServicePairing($db);
    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS portal_client_saml_entity ON portal_clients(saml_entity_id) WHERE saml_entity_id IS NOT NULL');
    if(!in_array('api_enabled',$columns,true))$db->exec('ALTER TABLE portal_clients ADD COLUMN api_enabled INTEGER NOT NULL DEFAULT 1');
    initializeServiceRoles($db);
    initializeSamlEncryption($db);
    migrateConnectedAdminLaunches($db);
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_status (
        client_id TEXT PRIMARY KEY NOT NULL, callback TEXT NOT NULL, confirmed_at INTEGER NOT NULL
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_users (
        client_id TEXT NOT NULL, user_id INTEGER NOT NULL, PRIMARY KEY (client_id, user_id)
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_grants (
        code TEXT PRIMARY KEY NOT NULL, client_id TEXT NOT NULL, challenge TEXT NOT NULL,
        user_id INTEGER NOT NULL, expires INTEGER NOT NULL
    )');
}

// Repair older CMS connections before rendering tiles or handling API requests.
function migrateConnectedAdminLaunches(PDO $db): void
{
    $rows=$db->query('SELECT id,name,callback,launch_uri,application_id FROM portal_clients')->fetchAll(PDO::FETCH_ASSOC);
    $update=$db->prepare('UPDATE portal_clients SET application_id=?,launch_uri=? WHERE id=? AND callback=?');
    foreach($rows as $row){
        $callback=$row['callback']??'';
        if(!is_string($callback)||!str_ends_with($callback,'/portal-login'))continue;
        $parts=parse_url($callback);
        if(($parts['scheme']??'')!=='https'||isset($parts['user'])||isset($parts['query'])||isset($parts['fragment']))continue;
        $isCms=($row['application_id']??'')==='vcard-cms'
            ||preg_match('/\bvcard(?:[\s_-]*cms)?\b/i',$row['name']??'')===1;
        if(!$isCms)continue;
        $target=substr($callback,0,-strlen('portal-login')).'admin';
        if(($row['application_id']??'')!=='vcard-cms'||($row['launch_uri']??'')!==$target)$update->execute(['vcard-cms',$target,$row['id'],$callback]);
    }
}
function registerConnectedApplication(PDO $db,string $id,string $hash,string $callback,mixed $application): bool
{
    if($application!=='vcard-cms'||!str_ends_with($callback,'/portal-login'))return false;
    $target=substr($callback,0,-strlen('portal-login')).'admin';
    $stmt=$db->prepare('UPDATE portal_clients SET application_id=?,launch_uri=? WHERE id=? AND secret_hash=? AND callback=?');
    $stmt->execute(['vcard-cms',$target,$id,$hash,$callback]);return $stmt->rowCount()===1;
}

function connectedServices(PDO $db, int $userId, bool $all = false): array
{
    $stmt = $db->prepare('SELECT c.id, c.name, c.description, COALESCE(c.launch_uri, c.url) AS url, c.callback, c.icon, c.saml_entity_id, c.api_enabled, s.confirmed_at
        FROM portal_clients c LEFT JOIN portal_client_status s ON s.client_id = c.id AND s.callback = c.callback
        WHERE ? OR EXISTS (
        SELECT 1 FROM portal_client_users a WHERE a.client_id = c.id AND a.user_id = ?)
        ORDER BY c.name COLLATE NOCASE, c.id');
    $stmt->execute([(int) $all, $userId]);
    $items=$stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach($items as &$item)$item['order_key']='client:'.$item['id'];unset($item);
    return sortServiceItems($db,$items);
}

function confirmConnectedService(PDO $db, string $id, string $hash, string $callback): void
{
    $stmt = $db->prepare('INSERT INTO portal_client_status (client_id, callback, confirmed_at)
        SELECT id, callback, ? FROM portal_clients WHERE id = ? AND secret_hash = ? AND callback = ?
        ON CONFLICT(client_id) DO UPDATE SET callback = excluded.callback, confirmed_at = excluded.confirmed_at');
    $stmt->execute([time(), $id, $hash, $callback]);
}

function saveConnectedService(PDO $db, array $input, bool $transaction=true): ?array
{
    [$name, $description, $url] = serviceFields($input);
    $callback = httpsServiceCallback($input, $url);
    $entity = $input['saml_entity_id'] ?? '';
    if (!is_string($entity) || strlen($entity)>2048 || preg_match('/[\x00-\x20\x7f<>"\\\\]/',$entity) || ($entity!=='' && !preg_match('/\A(?:https:\/\/|urn:)/',$entity))) throw new InvalidArgumentException('Bitte eine gültige SAML-Entity-ID (HTTPS oder URN) eingeben.');
    $entity = $entity !== '' ? $entity : null;
    $apiEnabled=!isset($input['external_saml']);
    if(!$apiEnabled&&$entity===null)throw new InvalidArgumentException('Für einen externen SAML-Dienst wird eine SP-Entity-ID benötigt.');
    $duplicate=$db->prepare("SELECT id FROM portal_clients WHERE COALESCE(saml_entity_id,'urn:production-portal:service:' || id)=? AND id<>?");
    $duplicate->execute([$entity ?? $callback,$input['client_id']??'']);
    if($entity!==null && $duplicate->fetchColumn()!==false)throw new InvalidArgumentException('Diese SAML-Entity-ID wird bereits verwendet.');
    $icon = $input['icon'] ?? '';
    if (!is_string($icon) || ($icon !== '' && !isset(serviceIconOptions()[$icon]))) {
        throw new InvalidArgumentException('Bitte ein verfügbares Symbol auswählen.');
    }
    $id = $input['client_id'] ?? '';
    if ($id !== '' && !validToken($id)) {
        throw new InvalidArgumentException('Ungültige Dienst-ID.');
    }
    $initialUsers=isset($input['initial_access_present'])?initialServiceUsers($db,$input):null;
    if($transaction)$db->beginTransaction();
    try {
        $credentials = null;
        if ($id === '') {
            $id = token();
            $secret = token();
            $db->prepare('INSERT INTO portal_clients (id,secret_hash,name,description,url,callback,icon) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$id, hash('sha256', $secret), $name, $description, $url, $callback, $icon]);
            $credentials = ['id' => $id, 'secret' => $secret];
        } else {
            $db->prepare('DELETE FROM portal_client_keys WHERE client_id=? AND EXISTS(SELECT 1 FROM portal_clients WHERE id=? AND callback<>?)')->execute([$id,$id,$callback]);
            $db->prepare('DELETE FROM portal_pair_codes WHERE client_id=?')->execute([$id]);
            $stmt = $db->prepare('UPDATE portal_clients SET launch_uri = CASE WHEN callback = ? THEN launch_uri ELSE NULL END WHERE id = ?');
            $stmt->execute([$callback,$id]);
            $stmt = $db->prepare('UPDATE portal_clients SET name = ?, description = ?, url = ?, callback = ?, icon = ? WHERE id = ?');
            $stmt->execute([$name, $description, $url, $callback, $icon, $id]);
            if ($stmt->rowCount() !== 1) {
                throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
            }
            $db->prepare('DELETE FROM portal_client_keys WHERE client_id=? AND EXISTS(SELECT 1 FROM portal_client_status WHERE client_id=? AND callback<>?)')->execute([$id,$id,$callback]);
            $db->prepare('DELETE FROM portal_client_status WHERE client_id = ? AND callback <> ?')->execute([$id, $callback]);
            $db->prepare('DELETE FROM portal_client_grants WHERE client_id = ?')->execute([$id]);
        }
        $db->prepare('UPDATE portal_clients SET saml_entity_id=?,api_enabled=? WHERE id=?')->execute([$entity,(int)$apiEnabled,$id]);
        if(!$apiEnabled){$db->prepare('DELETE FROM portal_client_keys WHERE client_id=?')->execute([$id]);$db->prepare('DELETE FROM portal_pair_codes WHERE client_id=?')->execute([$id]);$credentials=null;}
        saveSamlLogoutMetadata($db,$id,$input);
        saveSamlEncryption($db,$id,$input);
        saveServiceRoleCatalog($db,$id,$input);
        if($initialUsers!==null)saveConnectedServiceAccess($db,array_replace($input,['client_id'=>$id,'users'=>array_map('strval',$initialUsers)]),false);
        if($transaction)$db->commit();
        return $credentials;
    } catch (\Throwable $e) { if($transaction&&$db->inTransaction())$db->rollBack();throw $e; }
}

function saveConnectedServiceAccess(PDO $db, array $input,bool $transaction=true): void
{
    $id = $input['client_id'] ?? null;
    if (!validToken($id)) {
        throw new InvalidArgumentException('Ungültige Dienst-ID.');
    }
    $users = $input['users'] ?? [];
    if (!is_array($users)) {
        throw new InvalidArgumentException('Ungültige Kontofreigaben.');
    }
    foreach ($users as $user) {
        if (!is_string($user) || !ctype_digit($user) || (int) $user < 1) {
            throw new InvalidArgumentException('Ungültige Kontofreigaben.');
        }
    }

    if($transaction)$db->beginTransaction();
    try {
        if (connectedServiceCallback($db, $id) === null) {
            throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
        }
        $required=$db->prepare('SELECT require_admin FROM portal_clients WHERE id = ?');$required->execute([$id]);
        if((int)$required->fetchColumn()===1){
            $ids=array_values(array_unique($users));
            $count=0;
            if($ids){$admins=$db->prepare('SELECT COUNT(*) FROM users WHERE active = 1 AND admin = 1 AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$admins->execute($ids);$count=(int)$admins->fetchColumn();}
            if($count<1)throw new InvalidArgumentException('Für diesen Dienst muss mindestens ein aktiver Administrator freigegeben bleiben.');
        }
        $db->prepare('DELETE FROM portal_client_users WHERE client_id = ? AND user_id IN (SELECT id FROM users WHERE active = 1)')->execute([$id]);
        $grant = $db->prepare('INSERT INTO portal_client_users SELECT ?, id FROM users WHERE id = ? AND active = 1
            ON CONFLICT(client_id, user_id) DO NOTHING');
        foreach ($users as $user) {
            $grant->execute([$id, (int) $user]);
        }
        saveServiceRoleAssignments($db,$id,$input);
        queueConnectedNotification($db,$id);
        if($transaction)$db->commit();
    } catch (\Throwable $e) { if($transaction&&$db->inTransaction())$db->rollBack();throw $e; }
}

function defaultServiceCallback(string $url): string
{
    return rtrim(explode('?', $url, 2)[0], '/') . '/portal-login';
}

function httpsServiceCallback(array $input, string $url): string
{
    $value = settingsText($input, 'callback', 2048);
    try {
        $callback = httpsUrl($value !== '' ? $value : defaultServiceCallback($url));
        if(isset($input['external_saml']))return $callback;
        if (parse_url($callback, PHP_URL_QUERY) === null) {
            return $callback;
        }
    } catch (\RuntimeException) {
        // Use the form's validation message.
    }
    throw new InvalidArgumentException(isset($input['external_saml'])
        ? 'Bitte eine gültige HTTPS-ACS-Adresse ohne Zugangsdaten oder Fragment eingeben.'
        : 'Bitte eine HTTPS-Rücksprungadresse ohne URL-Parameter eingeben. Für externe SAML-Dienste den reinen SAML-Modus verwenden.');
}

function changeConnectedServiceKey(PDO $db, mixed $id, bool $remove): ?array
{
    if (!validToken($id)) {
        throw new InvalidArgumentException('Ungültige Dienst-ID.');
    }
    initializeServiceSessions($db);initializeSamlLogout($db);
    $db->beginTransaction();
    $secret = token();
    $stmt = $remove
        ? $db->prepare('DELETE FROM portal_clients WHERE id = ?')
        : $db->prepare('UPDATE portal_clients SET secret_hash = ? WHERE id = ?');
    $stmt->execute($remove ? [$id] : [hash('sha256', $secret), $id]);
    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
    }
    $db->prepare('DELETE FROM portal_client_keys WHERE client_id=?')->execute([$id]);
    $db->prepare('DELETE FROM portal_pair_codes WHERE client_id=?')->execute([$id]);
    $db->prepare('DELETE FROM portal_client_grants WHERE client_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM portal_client_status WHERE client_id = ?')->execute([$id]);
    foreach(['portal_service_codes','portal_service_tickets'] as $table)$db->prepare("DELETE FROM $table WHERE client_id=?")->execute([$id]);
    if ($remove) {
        foreach(['portal_saml_participants','portal_saml_logout_services'] as $table)$db->prepare("DELETE FROM $table WHERE client_id=?")->execute([$id]);
        foreach(['portal_saml_confirmations','portal_client_encryption','portal_client_roles','portal_client_role_options','portal_client_role_settings'] as $table)$db->prepare("DELETE FROM $table WHERE client_id=?")->execute([$id]);
        $db->prepare('DELETE FROM portal_client_users WHERE client_id = ?')->execute([$id]);
    }
    $db->commit();
    return $remove ? null : ['id' => $id, 'secret' => $secret];
}

function connectedServiceCallback(PDO $db, string $id): ?string
{
    $stmt = $db->prepare('SELECT callback FROM portal_clients WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetchColumn() ?: null;
}

function issueConnectedGrant(PDO $db, array $request, int $userId): string
{
    [$id, , $challenge, , $callback] = $request;
    $code = token();
    $db->prepare('DELETE FROM portal_client_grants WHERE expires <= ?')->execute([time()]);
    $stmt = $db->prepare('INSERT INTO portal_client_grants
        SELECT ?, c.id, ?, u.id, ? FROM portal_clients c JOIN portal_client_users a ON a.client_id = c.id
        JOIN users u ON u.id = a.user_id WHERE c.id = ? AND c.callback = ? AND u.id = ? AND u.active = 1');
    $stmt->execute([hash('sha256', $code), $challenge, time() + 60, $id, $callback, $userId]);
    if ($stmt->rowCount() !== 1) {
        throw new \DomainException('Für dieses Konto ist der Dienst nicht freigeschaltet oder die Verbindung wurde geändert.', 403);
    }
    bindServiceCode($db,$code,$id,$userId);
    return $code;
}

function redeemConnectedGrant(PDO $db, string $id, string $hash, string $code, string $verifier): ?string
{
    $stmt = $db->prepare('DELETE FROM portal_client_grants
        WHERE code = ? AND client_id = ? AND challenge = ? AND expires > ?
        AND EXISTS (SELECT 1 FROM portal_clients c WHERE c.id = client_id AND c.secret_hash = ?)
        AND EXISTS (SELECT 1 FROM portal_client_users a JOIN users u ON u.id = a.user_id
            WHERE a.client_id = portal_client_grants.client_id AND u.id = portal_client_grants.user_id AND u.active = 1)
        RETURNING user_id');
    $stmt->execute([hash('sha256', $code), $id, hash('sha256', $verifier), time(), $hash]);
    $subject = $stmt->fetchColumn();
    $stmt->closeCursor();
    return $subject === false ? null : (string) $subject;
}
