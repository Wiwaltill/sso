<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=$argv[1];$mode=$argv[2]??'init';
if($mode==='init')require __DIR__.'/auth-ui-fixture.php';
foreach(['local','settings','profile','email','connected-services','connected-api'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
$db=ProductionPortal\portalDb($root);$client=str_repeat('a',64);$other=str_repeat('b',64);
if($mode==='init'){
 ProductionPortal\initializeConnectedServices($db);ProductionPortal\initializeProfiles($db);ProductionPortal\initializeEmail($db);
 $db->prepare('INSERT INTO users(username,password,active) VALUES(?,?,1)')->execute(['member',password_hash('test-only-password',PASSWORD_DEFAULT)]);
 foreach([$client,$other] as $id){
  $db->prepare('INSERT INTO portal_clients(id,secret_hash,name,description,url,callback,icon,saml_entity_id) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,'hash','Example service '.$id[0],'','https://tool.example.org/','https://tool.example.org/acs?handler=saml&tenant=example','cloud','urn:example:'.$id[0]]);
  $db->prepare('INSERT INTO portal_client_users VALUES(?,1),(?,2)')->execute([$id,$id]);
 }
 $db->prepare('INSERT INTO portal_profiles(user_id,first_name,last_name) VALUES(1,?,?)')->execute(['Mara <script>bad</script>',str_repeat('LongName',35)]);
 ProductionPortal\saveAccountEmail($db,1,'person@example.org');
 ProductionPortal\samlCredentials($db);
}elseif($mode==='roles-on'){
 $db->prepare('INSERT INTO portal_client_role_settings VALUES(?,1) ON CONFLICT(client_id) DO UPDATE SET enabled=1')->execute([$client]);
}elseif($mode==='roles-off'){
 $db->prepare('UPDATE portal_client_role_settings SET enabled=0 WHERE client_id=?')->execute([$client]);
}elseif($mode==='role-value'){
 $db->prepare('INSERT INTO portal_client_role_options VALUES(?,?,?)')->execute([$client,'APP_ADMIN','Administrator']);
 $db->prepare('INSERT INTO portal_client_roles VALUES(?,1,?)')->execute([$client,'APP_ADMIN']);
}elseif($mode==='email'){
 ProductionPortal\saveAccountEmail($db,1,'changed@example.org');
}elseif($mode==='revoke'){
 $db->prepare('DELETE FROM portal_client_users WHERE client_id=? AND user_id=1')->execute([$client]);
}elseif($mode==='state'){
 ProductionPortal\samlInitialize($db);
 echo json_encode(['requests'=>(int)$db->query('SELECT COUNT(*) FROM portal_saml_requests')->fetchColumn(),'codes'=>(int)$db->query('SELECT COUNT(*) FROM portal_saml_codes')->fetchColumn(),'confirmations'=>$db->query('SELECT client_id,user_id,fields FROM portal_saml_confirmations ORDER BY client_id,user_id')->fetchAll(PDO::FETCH_ASSOC)]);
}else throw new RuntimeException('Unknown disposable test scenario');
