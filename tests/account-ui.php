<?php
declare(strict_types=1);
require $argv[1]??__DIR__.'/../src/AccountUi.php';
use PortalSuiteUi\AccountUi;
function verify(bool $ok):void {if(!$ok)throw new RuntimeException('Account UI regression');}
$account=['name'=>str_repeat('Langer Name ',8).'<script>','username'=>'example.user','email'=>'user@example.org','role'=>'Nutzer','sso'=>true];
ob_start();echo '<div class="suite-team"><section class="card card-body"><h1 class="h3">Team</h1><h2 class="h5">Konten</h2><form class="suite-account-row" method="post">';
AccountUi::row($account,fn()=>AccountUi::controls(['name'=>$account['name'],'roles'=>['admin'=>'Admin','user'=>'Nutzer'],'role'=>'user','active'=>true]));
echo '</form></section></div>';$team=ob_get_clean();
verify(!str_contains($team,'<dialog')&&!str_contains($team,'<script>'));
verify(str_contains($team,'name="role"')&&str_contains($team,'name="active"'));
ob_start();AccountUi::profile($account,'https://portal.example.org/index.php?tenant=example');$profile=ob_get_clean();
verify(str_contains($profile,'tenant=example&amp;page=profile')&&str_contains($profile,'rel="noopener noreferrer"'));
verify(str_contains($profile,'suite-profile-avatar')&&str_contains($profile,'Kontoverwaltung'));
ob_start();AccountUi::profile($account,null);$standalone=ob_get_clean();verify(!str_contains($standalone,'Kontoverwaltung'));
ob_start();AccountUi::controls(['name'=>'Own account','roles'=>['admin'=>'Admin'],'role'=>'admin','active'=>true,'disabled'=>true]);$disabled=ob_get_clean();verify(substr_count($disabled,' disabled')===3);
if(isset($argv[2]))file_put_contents($argv[2],'<main class="container py-4">'.$team.'<hr>'.$profile.'</main>');
echo "PASS shared inline accounts, escaping, protected controls and profile layout\n";
