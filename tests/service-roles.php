<?php
declare(strict_types=1);
foreach(['local','settings','connected-services','team'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
use function ProductionPortal\{initializeConnectedServices,saveConnectedService,saveConnectedServiceAccess,saveAccountTools,saveAccountServiceRoles,samlServiceRoles,serviceRoleData,changeConnectedServiceKey};
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function reject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Invalid role operation accepted');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,admin INTEGER,active INTEGER); INSERT INTO users VALUES (1,1,1),(2,0,1),(3,0,0)');
initializeConnectedServices($db);
$fields=['name'=>'Example service','description'=>'','url'=>'https://service.example.org/','icon'=>'cloud','initial_access_present'=>'1','initial_users'=>['1','2']];
$a=saveConnectedService($db,$fields);$id=$a['id'];$secret=$a['secret'];
$b=saveConnectedService($db,array_replace($fields,['name'=>'Other service']));
check(samlServiceRoles($db,$id,1)===null,'Existing services unexpectedly transmit portal admin role');
initializeConnectedServices($db);
check(count(ProductionPortal\connectedServices($db,2))===2,'Schema initialization changed existing grants');
$catalog=['client_id'=>$id,'role_catalog_present'=>'1','service_role_catalog'=>"APP_ADMIN | Verwaltung\nAPP_VIEWER | Lesen",'service_roles_enabled'=>'1'];
saveConnectedService($db,array_replace($fields,$catalog));
check(samlServiceRoles($db,$id,1)===[],'Portal administrators acquired automatic service roles');
$access=['client_id'=>$id,'users'=>['1','2'],'role_assignments_present'=>'1','service_roles'=>['2'=>['APP_ADMIN','APP_VIEWER','APP_ADMIN']]];
saveConnectedServiceAccess($db,$access);
check(samlServiceRoles($db,$id,2)===['APP_ADMIN','APP_VIEWER'],'Explicit multi-role assignment failed');
check(samlServiceRoles($db,$b['id'],2)===null,'Roles leaked between services');
check((int)$db->query('SELECT admin FROM users WHERE id=2')->fetchColumn()===0,'Service admin became portal admin');
saveConnectedService($db,$fields+['client_id'=>$id]);
saveConnectedServiceAccess($db,['client_id'=>$id,'users'=>['1','2']]);
check(samlServiceRoles($db,$id,2)===['APP_ADMIN','APP_VIEWER'],'Legacy forms removed role assignments/settings');
foreach(['BAD ROLE | Test',"APP_ADMIN | One\nAPP_ADMIN | Two","APP_ADMIN | \n",str_repeat('X',129)] as $text){
    reject(fn()=>saveConnectedService($db,array_replace($fields,$catalog,['service_role_catalog'=>$text])));
    check(samlServiceRoles($db,$id,2)===['APP_ADMIN','APP_VIEWER'],'Failed catalog update changed assignments');
}
reject(fn()=>saveConnectedService($db,array_replace($fields,$catalog,['service_role_catalog'=>'APP_VIEWER | Lesen'])));
reject(fn()=>saveConnectedServiceAccess($db,array_replace($access,['users'=>['1'],'service_roles'=>['1'=>['UNKNOWN']]])));
check(samlServiceRoles($db,$id,2)===['APP_ADMIN','APP_VIEWER'],'Invalid role operation did not roll back grant changes');
reject(fn()=>saveConnectedServiceAccess($db,array_replace($access,['service_roles'=>['3'=>['APP_ADMIN']]])));
reject(fn()=>saveConnectedServiceAccess($db,array_replace($access,['service_roles'=>'bad'])));
reject(fn()=>saveConnectedServiceAccess($db,array_replace($access,['service_roles'=>['2'=>[['APP_ADMIN']]]])));
$rows=['role_rows_present'=>'1','role_values'=>['APP_ADMIN','APP_VIEWER'],'role_labels'=>['Administration','Lesen']];
saveConnectedService($db,array_replace($fields,$catalog,$rows));
check(serviceRoleData($db)['catalog'][$id]['APP_ADMIN']==='Administration'&&samlServiceRoles($db,$id,2)===['APP_ADMIN','APP_VIEWER'],'Visual label editing changed role keys or assignments');
foreach([
 ['role_values'=>'bad'],['role_values'=>['APP_ADMIN']],['role_labels'=>[['bad'],'Lesen']],
 ['role_values'=>['APP_ADMIN','APP_ADMIN']],['role_values'=>array_fill(0,51,'A'),'role_labels'=>array_fill(0,51,'A')],
 ['role_values'=>['APP_ADMIN','bad value']],['role_labels'=>['','Lesen']],['role_values'=>['x'=>'APP_ADMIN','y'=>'APP_VIEWER']]
] as $invalid)reject(fn()=>saveConnectedService($db,array_replace($fields,$catalog,$rows,$invalid)));
$disabled=$catalog;unset($disabled['service_roles_enabled']);saveConnectedService($db,array_replace($fields,$disabled));
check(samlServiceRoles($db,$id,2)===null&&serviceRoleData($db)['assignments'][$id][2]===['APP_ADMIN','APP_VIEWER'],'Disabling transmission erased existing assignments');
saveConnectedService($db,array_replace($fields,$catalog));
changeConnectedServiceKey($db,$id,false);check(samlServiceRoles($db,$id,2)===['APP_ADMIN','APP_VIEWER'],'Key rotation erased roles');
saveConnectedServiceAccess($db,['client_id'=>$id,'users'=>['1']]);
saveConnectedServiceAccess($db,['client_id'=>$id,'users'=>['1','2']]);
check(samlServiceRoles($db,$id,2)===[],'Revoked roles resurrected on renewed access');
$db->beginTransaction();saveAccountTools($db,2,[$id]);saveAccountServiceRoles($db,2,['tool_roles_present'=>'1','tool_roles'=>[$id=>['APP_VIEWER']]]);$db->commit();
check(samlServiceRoles($db,$id,2)===['APP_VIEWER'],'Account editor did not assign service roles');
$db->beginTransaction();saveAccountServiceRoles($db,2,[]);$db->commit();check(samlServiceRoles($db,$id,2)===['APP_VIEWER'],'Legacy account editor erased roles');
$db->beginTransaction();saveAccountTools($db,2,[]);$db->commit();check(samlServiceRoles($db,$id,2)===[],'Account grant revocation retained roles');
$db->beginTransaction();saveAccountTools($db,2,[$id]);saveAccountServiceRoles($db,2,['tool_roles_present'=>'1','tool_roles'=>[$id=>['APP_VIEWER']]]);$db->commit();
$db->exec('UPDATE users SET active=0 WHERE id=2');
saveConnectedServiceAccess($db,['client_id'=>$id,'users'=>['1'],'role_assignments_present'=>'1']);
check(samlServiceRoles($db,$id,2)===[]&&serviceRoleData($db)['assignments'][$id][2]===['APP_VIEWER'],'Inactive account data was erased or transmitted');
$db->exec('UPDATE users SET active=1 WHERE id=2');
changeConnectedServiceKey($db,$id,true);
foreach(['portal_client_roles','portal_client_role_options','portal_client_role_settings'] as $table){$stmt=$db->prepare("SELECT COUNT(*) FROM $table WHERE client_id=?");$stmt->execute([$id]);check((int)$stmt->fetchColumn()===0,'Service deletion retained orphan roles');}
check(count(ProductionPortal\connectedServices($db,1))===1,'Role operations affected another service grant');
echo "PASS service-scoped roles, opt-in, no automatic privileges, atomic validation, legacy preservation, revocation, inactive accounts, account editor, key rotation and deletion\n";
