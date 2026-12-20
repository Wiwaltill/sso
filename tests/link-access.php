<?php
declare(strict_types=1);
require __DIR__.'/../src/local.php';
require __DIR__.'/../src/settings.php';
require __DIR__.'/../src/team.php';
use function ProductionPortal\{portalSettings,linkServicesForUser,saveService,saveLinkServiceAccess,saveAccountLinkServices};
function link_check(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function link_reject(callable $fn):void {try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Invalid access update accepted');}
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,admin INTEGER,active INTEGER)');
$db->exec('INSERT INTO users VALUES (1,1,1),(2,0,1),(3,0,0)');
$db->exec('CREATE TABLE portal_services (id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,description TEXT,url TEXT)');
$db->exec("INSERT INTO portal_services VALUES (1,'Old link','','https://old.example/')");
portalSettings($db);
foreach([1,2] as $user)link_check(count(linkServicesForUser($db,$user))===1,'Migration removed prior visibility');
link_check(linkServicesForUser($db,3)===[],'Inactive account can see migrated link');
saveService($db,['name'=>'New link','description'=>'New','url'=>'https://new.example/','icon'=>'cloud'],false);
foreach([1,2] as $user)link_check(array_column(linkServicesForUser($db,$user),'id')===[1],'New link implicitly granted');
portalSettings($db);link_check((int)$db->query('SELECT COUNT(*) FROM portal_service_users WHERE service_id=2')->fetchColumn()===0,'Migration rerun granted new links');
saveLinkServiceAccess($db,['service_id'=>'2','users'=>['2']]);
link_check(array_column(linkServicesForUser($db,2),'id')===[1,2],'Explicit grant missing');
link_check(array_column(linkServicesForUser($db,1),'id')===[1],'Admin bypassed personal grant');
foreach([['users'=>['3']],['users'=>['999']],['users'=>'bad'],['users'=>['2 OR 1=1']],['service_id'=>'999','users'=>['1']]] as $bad){
    link_reject(fn()=>saveLinkServiceAccess($db,array_replace(['service_id'=>'2'],$bad)));
    link_check(array_column(linkServicesForUser($db,2),'id')===[1,2],'Failed update changed grants');
}
$db->exec('INSERT INTO users VALUES (4,0,1)');link_check(linkServicesForUser($db,4)===[],'New account inherited old public links');
$db->beginTransaction();saveAccountLinkServices($db,4,['2']);$db->commit();
link_check(array_column(linkServicesForUser($db,4),'id')===[2],'Account create/edit does not assign link grants');
$db->beginTransaction();link_reject(fn()=>saveAccountLinkServices($db,4,['999']));$db->rollBack();
link_check(array_column(linkServicesForUser($db,4),'id')===[2],'Invalid account grant erased existing access');
saveLinkServiceAccess($db,['service_id'=>'2','users'=>[]]);
link_check(array_column(linkServicesForUser($db,2),'id')===[1]&&linkServicesForUser($db,4)===[],'Revocation not applied');
saveService($db,['id'=>'1'],true);link_check((int)$db->query('SELECT COUNT(*) FROM portal_service_users WHERE service_id=1')->fetchColumn()===0,'Deleted service left grants');
link_check(linkServicesForUser($db,1)===[],'Deleted link remains visible');
echo "Personal link grants, migration, new-account defaults, revocation and cleanup checks passed.\n";
