<?php
declare(strict_types=1);
require __DIR__.'/../src/team.php';
require __DIR__.'/../src/service-roles.php';
use function ProductionPortal\{saveAccountRole,saveAccountTools,deleteTeamAccount};
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function reject(callable $fn):void {try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Expected rejection');}
$db=new PDO('sqlite::memory:');
ProductionPortal\initializeServiceRoles($db);
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,admin INTEGER,active INTEGER)');
$db->exec('INSERT INTO users VALUES (1,1,1),(2,0,1)');
$db->exec('CREATE TABLE portal_clients (id TEXT PRIMARY KEY)');
$db->exec("INSERT INTO portal_clients VALUES ('cloud'),('planner')");
$db->exec('CREATE TABLE portal_client_users (client_id TEXT,user_id INTEGER,PRIMARY KEY(client_id,user_id))');
saveAccountRole($db,2,true,true,1);
check((int)$db->query('SELECT admin FROM users WHERE id=2')->fetchColumn()===1,'Promote another account');
reject(fn()=>saveAccountRole($db,1,false,true,1));
reject(fn()=>saveAccountRole($db,1,true,false,1));
saveAccountRole($db,2,false,true,1);
reject(fn()=>saveAccountRole($db,1,false,true,2));
saveAccountTools($db,2,['cloud','planner','cloud']);
check((int)$db->query('SELECT COUNT(*) FROM portal_client_users WHERE user_id=2')->fetchColumn()===2,'Tool assignments are deduplicated');
reject(fn()=>saveAccountTools($db,2,['deleted-tool']));
check((int)$db->query('SELECT COUNT(*) FROM portal_client_users WHERE user_id=2')->fetchColumn()===2,'Invalid tools preserve prior access');
saveAccountTools($db,2,[]);
check((int)$db->query('SELECT COUNT(*) FROM portal_client_users WHERE user_id=2')->fetchColumn()===0,'Revoke selected tools');
$db->exec("ALTER TABLE users ADD COLUMN username TEXT");
$db->exec("ALTER TABLE users ADD COLUMN password TEXT");
$db->exec('ALTER TABLE users ADD COLUMN stromplaner INTEGER DEFAULT 0');
$db->exec('ALTER TABLE users ADD COLUMN "production-cloud" INTEGER DEFAULT 0');
$db->exec("UPDATE users SET username='test-user', password='old' WHERE id=2");
foreach (['portal_profiles','portal_account_emails','portal_password_links','portal_remembered_logins','portal_client_grants','grants'] as $table) {
    $db->exec("CREATE TABLE $table (user_id INTEGER)");
    $db->exec("INSERT INTO $table VALUES (2)");
}
saveAccountTools($db,2,['cloud']);
$db->exec("INSERT INTO portal_client_roles VALUES ('cloud',2,'APP_VIEWER')");
reject(fn()=>deleteTeamAccount($db,1,1));
reject(fn()=>deleteTeamAccount($db,1,2));
deleteTeamAccount($db,2,1);
check((int)$db->query('SELECT active FROM users WHERE id=2')->fetchColumn()===0,'Deleted identity cannot authenticate');
check($db->query('SELECT username FROM users WHERE id=2')->fetchColumn()!=='test-user','Deleted identity is anonymized');
foreach (['portal_profiles','portal_account_emails','portal_password_links','portal_remembered_logins','portal_client_users','portal_client_roles','portal_client_grants','grants'] as $table) check((int)$db->query("SELECT COUNT(*) FROM $table WHERE user_id=2")->fetchColumn()===0,'Related account records removed');
reject(fn()=>saveAccountRole($db,2,true,true,1));
reject(fn()=>deleteTeamAccount($db,2,1));
$db->exec('INSERT INTO users (admin,active) VALUES (0,1)');
check((int)$db->lastInsertId()>2,'Deleted portal identity must never be reassigned');
echo "Team role and tool regression checks passed.\n";
