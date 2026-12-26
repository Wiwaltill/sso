<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
return ['root_levels'=>2,'repository'=>'Wiwaltill/sso','scope'=>['.htaccess','src/','public/','scripts/','config.example.php','portal-version.json'],'protected'=>['config.local.php','portal.sqlite']];
