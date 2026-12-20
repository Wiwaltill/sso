<?php
declare(strict_types=1);
require __DIR__.'/../src/local.php';
require __DIR__.'/../src/settings.php';
require __DIR__.'/../src/connected-services.php';
use function ProductionPortal\{initializeConnectedServices,serviceOrderCatalog,saveServiceOrder,sortServiceItems,connectedServices};
function order_check(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function order_reject(callable $fn):void {try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Invalid ordering accepted');}
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,admin INTEGER,active INTEGER)');
$db->exec('INSERT INTO users VALUES (1,1,1),(2,0,1)');
initializeConnectedServices($db);ProductionPortal\portalSettings($db);
$db->exec("INSERT INTO portal_clients (id,secret_hash,name,description,url,callback,icon) VALUES ('a','key','Alpha','','https://a.example/','https://a.example/portal-login','cloud'),('b','key','Beta','','https://b.example/','https://b.example/portal-login','plug')");
$db->exec("INSERT INTO portal_client_users VALUES ('a',1),('b',1),('b',2)");
$db->exec("INSERT INTO portal_services VALUES (1,'Link','','https://link.example/')");
$apps=['production-cloud'=>['Legacy','Cloud']];$config=['apps'=>['production-cloud'=>['url'=>'https://cloud.example/']]];
$keys=static fn(array $items):array=>array_column($items,'order_key');
$initial=['sso:production-cloud','client:a','client:b','link:1'];
order_check($keys(serviceOrderCatalog($db,$apps,$config))===$initial,'Existing natural order changed before sorting');
$desired=['link:1','client:b','sso:production-cloud','client:a'];
saveServiceOrder($db,json_encode($desired),$apps,$config);
order_check($keys(serviceOrderCatalog($db,$apps,$config))===$desired,'Mixed service order not persisted');
order_check(array_column(connectedServices($db,1),'id')===['b','a'],'Connected services use different order');
order_check(array_column(connectedServices($db,2),'id')===['b'],'Sorting exposed ungranted services');
$cards=[['order_key'=>'client:a'],['order_key'=>'link:1']];
order_check($keys(sortServiceItems($db,$cards))===['link:1','client:a'],'Filtered dashboard subset lost global order');
foreach(['{bad',json_encode(['link:1','link:1']),json_encode(['evil']),json_encode([['client:a']]),json_encode(array_slice($desired,1))] as $input){
    order_reject(fn()=>saveServiceOrder($db,$input,$apps,$config));
    order_check($keys(serviceOrderCatalog($db,$apps,$config))===$desired,'Rejected input changed saved order');
}
$db->exec("INSERT INTO portal_services VALUES (2,'New link','','https://new.example/')");
order_reject(fn()=>saveServiceOrder($db,json_encode($desired),$apps,$config));
order_check($keys(serviceOrderCatalog($db,$apps,$config))===array_merge($desired,['link:2']),'New service was not appended');
$db->exec("DELETE FROM portal_clients WHERE id='a'");
order_check(!in_array('client:a',$keys(serviceOrderCatalog($db,$apps,$config)),true),'Deleted service remains in ordering UI');
$db->exec("INSERT INTO portal_disabled_sso VALUES ('production-cloud')");
order_check(!in_array('sso:production-cloud',$keys(serviceOrderCatalog($db,$apps,$config)),true),'Disabled legacy service remains in ordering UI');
echo "Service order, stable defaults, grants, concurrent changes and validation checks passed.\n";
