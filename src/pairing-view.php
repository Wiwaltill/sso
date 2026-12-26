<?php declare(strict_types=1);
$handle=$_GET['handle']??null;
$pending=ProductionPortal\validToken($handle)?($_SESSION['service_pairings'][$handle]??null):null;
$next=$_SESSION['pairing_next']??null;
?>
<section class="card card-body mx-auto col-lg-8">
<h1 class="h3">Dienst verbinden</h1>
<?php if($pending&&$pending['expires']>time()):
$existing=$db->prepare('SELECT id,name FROM portal_clients WHERE callback=?');$existing->execute([$pending['callback']]);$existing=$existing->fetch(PDO::FETCH_ASSOC);
?>
<p>Das Tool <strong><?= e($pending['name']) ?></strong> möchte sich mit diesem Portal verbinden. Prüfe die Zieladressen, bevor du die Verbindung bestätigst.</p>
<dl class="text-break"><dt>Startadresse</dt><dd><?= e($pending['url']) ?></dd><dt>SAML-Rücksprungadresse</dt><dd><?= e($pending['callback']) ?></dd><dt>Rückkehr zur Einrichtung</dt><dd><?= e($pending['return_uri']) ?></dd></dl>
<form method="post" action="?page=pairing" class="vstack gap-3">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="handle" value="<?= e($handle) ?>">
<?php if($existing): ?><p>Der vorhandene Dienst <strong><?= e($existing['name']) ?></strong> wird wiederverwendet. Dienst-ID, bisherige Schlüssel, Konten und Freigaben bleiben erhalten. Freigaben kannst du in der Dienstverwaltung ändern.</p>
<?php else:
$pairingUsers=$db->query('SELECT u.id,u.username,p.first_name,p.last_name FROM users u LEFT JOIN portal_profiles p ON p.user_id=u.id WHERE u.active=1 ORDER BY u.username')->fetchAll(PDO::FETCH_ASSOC);
$editing=false;$selectedServiceUsers=[];require __DIR__.'/service-initial-access.php';
endif ?>
<p class="small text-body-secondary">Die Kopplung selbst erteilt keine Kontofreigaben. Im Tool bleiben vorhandene Rollen erhalten; neue SSO-Verbindungen werden dort erst nach Prüfung der Kontozuordnungen aktiviert.</p>
<button class="btn btn-primary align-self-start" name="action" value="pair_approve">Verbindung bestätigen</button>
<a href="index.php">Abbrechen und zum Portal zurück</a>
</form>
<?php elseif(is_string($next)):unset($_SESSION['pairing_next']); ?>
<p>Die Verbindung ist bestätigt. Kehre zum Tool zurück, um die Einrichtung abzuschließen.</p><a class="btn btn-primary align-self-start" data-pairing-continue href="<?= e($next) ?>">Weiter zum Tool</a>
<?php else: ?><p>Die Einrichtung ist abgelaufen oder bereits abgeschlossen. Bitte starte sie erneut in den Einstellungen des Tools.</p><a href="index.php">Zur Übersicht</a><?php endif ?>
</section>
