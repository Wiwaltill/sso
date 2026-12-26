<?php
declare(strict_types=1);
// Used only with a disposable root created by the browser test.
if(PHP_SAPI!=='cli')exit(1);
$root=$argv[1];
require __DIR__.'/../src/local.php';
ProductionPortal\initializePortal($root,'fixture',password_hash('test-only-password',PASSWORD_DEFAULT));
$db=ProductionPortal\portalDb($root);$db->exec('UPDATE users SET stromplaner=0,"production-cloud"=0');
file_put_contents($root.'/config.local.php','<?php return '.var_export(['portal_url'=>'https://portal.example.org/index.php','apps'=>[]],true).';');

require __DIR__.'/../src/settings.php';
require __DIR__.'/../src/connected-services.php';
ProductionPortal\portalSettings($db);
ProductionPortal\initializeConnectedServices($db);
$db->exec("INSERT INTO portal_services(id,name,description,url) VALUES(1,'Example link','Link service','https://app.example.org/path?view=team&sort=name'),(2,'Private link','Not granted','https://private.example.org/')");
$db->exec('INSERT INTO portal_service_users SELECT 1,id FROM users');
$db->exec("INSERT INTO portal_clients(id,secret_hash,name,description,url,callback,icon,launch_uri) VALUES('example','unused','Example tool','Connected service','https://tool.example.org/','https://tool.example.org/portal-login','cloud','https://tool.example.org/admin')");
$db->exec("INSERT INTO portal_client_users SELECT 'example',id FROM users");
