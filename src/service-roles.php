<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;
use InvalidArgumentException;

function initializeServiceRoles(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_role_settings (client_id TEXT PRIMARY KEY, enabled INTEGER NOT NULL DEFAULT 0)');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_role_options (client_id TEXT NOT NULL, value TEXT NOT NULL, label TEXT NOT NULL, PRIMARY KEY(client_id,value))');
    $db->exec('CREATE TABLE IF NOT EXISTS portal_client_roles (client_id TEXT NOT NULL, user_id INTEGER NOT NULL, role_value TEXT NOT NULL, PRIMARY KEY(client_id,user_id,role_value))');
}

function serviceRoleData(PDO $db): array
{
    $data=['enabled'=>[], 'catalog'=>[], 'assignments'=>[]];
    foreach($db->query('SELECT client_id,enabled FROM portal_client_role_settings') as $row)$data['enabled'][$row['client_id']]=(bool)$row['enabled'];
    foreach($db->query('SELECT client_id,value,label FROM portal_client_role_options ORDER BY value') as $row)$data['catalog'][$row['client_id']][$row['value']]=$row['label'];
    foreach($db->query('SELECT client_id,user_id,role_value FROM portal_client_roles ORDER BY role_value') as $row)$data['assignments'][$row['client_id']][$row['user_id']][]=$row['role_value'];
    return $data;
}

// Called inside the service/account transaction. Omitted markers preserve older forms.
function saveServiceRoleCatalog(PDO $db,string $client,array $input): void
{
    if(!isset($input['role_catalog_present']))return;
    $entries=[];
    if(isset($input['role_rows_present'])){
        $values=$input['role_values']??[];$labels=$input['role_labels']??[];
        if(!is_array($values)||!is_array($labels)||!array_is_list($values)||!array_is_list($labels)||count($values)!==count($labels)||count($values)>50)throw new InvalidArgumentException('Bitte die Rollenliste prüfen (höchstens 50 Rollen).');
        foreach($values as $i=>$value){
            if(!is_string($value)||!is_string($labels[$i]))throw new InvalidArgumentException('Bitte die Rollenliste prüfen.');
            if(trim($value)===''&&trim($labels[$i])==='')continue;
            $entries[]=[$value,$labels[$i]];
        }
    }else{
        // Accept already opened forms from before the visual role editor.
        $text=$input['service_role_catalog']??'';
        if(!is_string($text)||strlen($text)>20000||preg_match('//u',$text)!==1)throw new InvalidArgumentException('Bitte den Rollenkatalog prüfen (höchstens 50 Rollen).');
        foreach(preg_split('/\R/u',$text)?:[] as $line){
            if(trim($line)==='')continue;
            $parts=explode('|',$line,2);$entries[]=[$parts[0],$parts[1]??$parts[0]];
        }
    }
    $roles=[];
    foreach($entries as [$value,$label]){
        $value=trim($value);$label=trim($label);
        if(!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}\z/',$value)||$label===''||strlen($label)>240||preg_match('//u',$label)!==1||preg_match('/[\x00-\x1f\x7f]/',$label)||isset($roles[$value]))throw new InvalidArgumentException('Jede Rolle benötigt einen Namen und eine eindeutige SAML-Kennung (Buchstaben, Zahlen, Punkt, Unterstrich, Doppelpunkt oder Bindestrich).');
        $roles[$value]=$label;
        if(count($roles)>50)throw new InvalidArgumentException('Pro Dienst sind höchstens 50 Rollen möglich.');
    }
    $assigned=$db->prepare('SELECT DISTINCT role_value FROM portal_client_roles WHERE client_id=?');$assigned->execute([$client]);
    foreach($assigned->fetchAll(PDO::FETCH_COLUMN) as $value)if(!array_key_exists($value,$roles))throw new InvalidArgumentException('Eine zugewiesene Rolle kann nicht entfernt werden. Bitte zuerst die Zuweisungen speichern und danach die Rolle entfernen.');
    $db->prepare('DELETE FROM portal_client_role_options WHERE client_id=?')->execute([$client]);
    $insert=$db->prepare('INSERT INTO portal_client_role_options VALUES (?,?,?)');
    foreach($roles as $value=>$label)$insert->execute([$client,(string)$value,$label]);
    $db->prepare('INSERT INTO portal_client_role_settings VALUES (?,?) ON CONFLICT(client_id) DO UPDATE SET enabled=excluded.enabled')->execute([$client,(int)isset($input['service_roles_enabled'])]);
}

function saveUserServiceRoles(PDO $db,string $client,int $user,mixed $roles): void
{
    if(!is_array($roles)||count($roles)>50)throw new InvalidArgumentException('Bitte die Dienstrollen prüfen.');
    $known=$db->prepare('SELECT value FROM portal_client_role_options WHERE client_id=?');$known->execute([$client]);$catalog=$known->fetchAll(PDO::FETCH_COLUMN);
    foreach($roles as $role)if(!is_string($role)||!in_array($role,$catalog,true))throw new InvalidArgumentException('Eine ausgewählte Rolle ist für diesen Dienst nicht verfügbar. Bitte die Seite aktualisieren.');
    $grant=$db->prepare('SELECT 1 FROM portal_client_users WHERE client_id=? AND user_id=?');$grant->execute([$client,$user]);$allowed=$grant->fetchColumn();$grant->closeCursor();
    // Removing access also removes its role assignments; selecting roles never grants access.
    $db->prepare('DELETE FROM portal_client_roles WHERE client_id=? AND user_id=?')->execute([$client,$user]);
    if(!$allowed)return;
    $insert=$db->prepare('INSERT INTO portal_client_roles VALUES (?,?,?)');
    foreach(array_unique($roles) as $role)$insert->execute([$client,$user,$role]);
}

function saveServiceRoleAssignments(PDO $db,string $client,array $input): void
{
    // Also cover grants revoked through older forms.
    $db->prepare('DELETE FROM portal_client_roles WHERE client_id=? AND NOT EXISTS (SELECT 1 FROM portal_client_users a WHERE a.client_id=portal_client_roles.client_id AND a.user_id=portal_client_roles.user_id)')->execute([$client]);
    if(!isset($input['role_assignments_present']))return;
    $roles=$input['service_roles']??[];
    if(!is_array($roles)||count($roles)>10000)throw new InvalidArgumentException('Bitte die Dienstrollen prüfen.');
    $users=$db->query('SELECT id FROM users WHERE active=1')->fetchAll(PDO::FETCH_COLUMN);
    $activeIds=array_map('intval',$users);
    foreach($roles as $id=>$values)if(!ctype_digit((string)$id)||!in_array((int)$id,$activeIds,true))throw new InvalidArgumentException('Ungültiges Konto für Dienstrollen.');
    foreach($users as $id)saveUserServiceRoles($db,$client,(int)$id,$roles[$id]??[]);
}

function saveAccountServiceRoles(PDO $db,int $user,array $input): void
{
    if(!isset($input['tool_roles_present']))return;
    $roles=$input['tool_roles']??[];
    if(!is_array($roles)||count($roles)>500)throw new InvalidArgumentException('Bitte die Dienstrollen prüfen.');
    $clients=$db->query('SELECT id FROM portal_clients')->fetchAll(PDO::FETCH_COLUMN);
    foreach($roles as $client=>$values)if(!in_array($client,$clients,true))throw new InvalidArgumentException('Ein Dienst ist nicht mehr verfügbar. Bitte die Seite aktualisieren.');
    foreach($clients as $client)saveUserServiceRoles($db,$client,$user,$roles[$client]??[]);
}

// null means unmanaged: do not send an attribute or change existing application roles.
function samlServiceRoles(PDO $db,string $client,int $user): ?array
{
    $stmt=$db->prepare('SELECT enabled FROM portal_client_role_settings WHERE client_id=?');$stmt->execute([$client]);$enabled=$stmt->fetchColumn();$stmt->closeCursor();
    if(!$enabled)return null;
    $stmt=$db->prepare('SELECT r.role_value FROM portal_client_roles r JOIN portal_client_role_options o ON o.client_id=r.client_id AND o.value=r.role_value JOIN portal_client_users a ON a.client_id=r.client_id AND a.user_id=r.user_id JOIN users u ON u.id=r.user_id AND u.active=1 WHERE r.client_id=? AND r.user_id=? ORDER BY r.role_value');
    $stmt->execute([$client,$user]);return $stmt->fetchAll(PDO::FETCH_COLUMN);
}
