<?php
declare(strict_types=1);
// Used only with a disposable root created by the browser test.
if(PHP_SAPI!=='cli')exit(1);
$root=$argv[1];
require __DIR__.'/../src/local.php';
ProductionPortal\initializePortal($root,'fixture',password_hash('test-only-password',PASSWORD_DEFAULT));
$db=ProductionPortal\portalDb($root);$db->exec('UPDATE users SET stromplaner=0,"production-cloud"=0');
file_put_contents($root.'/config.local.php','<?php return '.var_export(['portal_url'=>'https://portal.example.org/index.php','apps'=>[]],true).';');

// Other suites reuse only the empty portal; service navigation is an explicit scenario.
if (($argv[2] ?? '') !== '--services') return;
require __DIR__.'/../src/settings.php';
require __DIR__.'/../src/connected-services.php';
ProductionPortal\portalSettings($db);
ProductionPortal\initializeConnectedServices($db);
$db->exec("INSERT INTO portal_services(id,name,description,url) VALUES(1,'Example link','Link service','https://app.example.org/path?view=team&sort=name'),(2,'Private link','Not granted','https://private.example.org/')");
$db->exec('INSERT INTO portal_service_users SELECT 1,id FROM users');
$db->exec("INSERT INTO portal_clients(id,secret_hash,name,description,url,callback,icon,launch_uri) VALUES('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa','a0fab1377f49a759b57f63318262ebe89fabfc990e8e93ceac2984561482b9d4','Example tool','Connected service','https://tool.example.org/','https://tool.example.org/portal-login','cloud','https://tool.example.org/admin')");
$db->exec("INSERT INTO portal_client_users SELECT 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',id FROM users");

require __DIR__.'/../src/auth.php';require __DIR__.'/../src/sessions.php';
require __DIR__.'/../src/connected-api.php';
$account=$db->query('SELECT * FROM users LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$expires=time()+3600;
ProductionPortal\initializeRememberedLogins($db);ProductionPortal\initializeSessions($db);
$_SESSION=['expires'=>time()+1800];ProductionPortal\registerPortalSession($db,$account);
$ticket=ProductionPortal\issueServiceTicket($db,str_repeat('a',64),hash('sha256',str_repeat('b',64)),$account,$_SESSION['portal_session'],$expires);
file_put_contents($root.'/service-ticket.json',json_encode(['sub'=>(string)$account['id'],'ticket'=>$ticket]));
