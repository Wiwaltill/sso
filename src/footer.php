<?php
declare(strict_types=1);
require_once __DIR__.'/portal-updater/footer.php';
PortalSuiteUi\footer('Produktionsportal','Wiwaltill/sso',!empty($user['admin'])?'index.php?page=updates':null);
