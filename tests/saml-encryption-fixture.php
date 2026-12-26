<?php
declare(strict_types=1);
require __DIR__.'/auth-ui-fixture.php';
foreach(['settings','profile','email','connected-services'] as $name)require_once __DIR__.'/../src/'.$name.'.php';
ProductionPortal\initializeConnectedServices($db);
$db->prepare('INSERT INTO users(username,password,active) VALUES (?,?,1)')->execute(['member',password_hash('test-only-password',PASSWORD_DEFAULT)]);
ProductionPortal\saveConnectedService($db,['name'=>'Encryption fixture','description'=>'','url'=>'https://service.example.org/','callback'=>'https://service.example.org/wp-login.php?saml_acs','saml_entity_id'=>'urn:example:encryption','external_saml'=>'1','icon'=>'cloud','initial_access_present'=>'1','initial_users'=>['1']]);
$certificates=[];
foreach([1,2] as $index){
 $options=['config'=>__DIR__.'/../src/saml/openssl.cnf','digest_alg'=>'sha256','private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048];
 $key=openssl_pkey_new($options);$csr=openssl_csr_new(['commonName'=>'Example fixture '.$index],$key,$options);$cert=openssl_csr_sign($csr,null,$key,365,$options);openssl_x509_export($cert,$pem);$certificates[]=$pem;
}
file_put_contents($root.'/encryption-fixture.json',json_encode(['certificates'=>$certificates],JSON_THROW_ON_ERROR));
