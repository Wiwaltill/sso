<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../src/local.php';
require __DIR__.'/../src/notifications.php';
$config=require __DIR__.'/../config.local.php';
ProductionPortal\dispatchConnectedNotifications(ProductionPortal\portalDb(dirname(__DIR__)),ProductionPortal\httpsUrl($config['portal_url']));
