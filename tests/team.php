<?php
declare(strict_types=1);
require __DIR__.'/../src/team.php';
use function ProductionPortal\{saveAccountRole,saveAccountTools};
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function reject(callable $fn):void {try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Expected rejection');}
$db=new PDO('sqlite::memory:');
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
echo "Team role and tool regression checks passed.\n";
