<?php declare(strict_types=1);
$factorId=(int)$user['id'];$mfa=ProductionPortal\mfaEnabled($db,$factorId);
$totpActive=(bool)$db->query('SELECT COUNT(*) FROM portal_mfa WHERE user_id='.$factorId)->fetchColumn();
$keys=$db->query('SELECT id,name FROM portal_passkeys WHERE user_id='.$factorId.' ORDER BY created')->fetchAll(PDO::FETCH_ASSOC);
$recentMfa=ProductionPortal\recentMfa();
$setup=$_SESSION['totp_setup']??null;
if($setup && $setup['expires']<=time()){unset($_SESSION['totp_setup']);$setup=null;}
?>
<section class="card mt-4"><div class="card-body p-4">
<h2 class="h5"><i class="bi bi-shield-lock-fill me-1" aria-hidden="true"></i>Zwei-Faktor-Anmeldung</h2>
<p class="small text-body-secondary">Nach dem Passwort bestätigst du deine Anmeldung mit einer Authenticator-App, einem Passkey oder Sicherheitsschlüssel. Ein Passwort-Reset entfernt diesen Schutz nicht. Änderungen melden andere Geräte ab.</p>
<p><span class="badge <?= $mfa?'text-bg-success':'text-bg-secondary' ?>"><?= $mfa?'Aktiv':'Noch nicht eingerichtet' ?></span></p>
<?php if(isset($_SESSION['recovery_codes'])): $codes=$_SESSION['recovery_codes'];unset($_SESSION['recovery_codes']); ?>
<aside class="alert alert-warning"><h3 class="h6">Wiederherstellungscodes sicher aufbewahren</h3><p class="small">Diese Codes werden nur jetzt angezeigt. Jeder Code funktioniert einmal, falls dein zweiter Faktor fehlt.</p><ul class="row list-unstyled mb-0"><?php foreach($codes as $code): ?><li class="col-sm-6"><code><?= e($code) ?></code></li><?php endforeach ?></ul></aside>
<?php endif ?>
<?php if($setup): ?>
<form method="post" class="vstack gap-2 mb-3"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="mfa_activate">
<p class="small mb-0">Scanne den QR-Code mit deiner Authenticator-App oder gib den Schlüssel manuell ein: zeitbasiert (TOTP), 6 Stellen, 30 Sekunden.</p>
<img class="totp-qr align-self-start" data-totp-qr data-totp-uri="<?= e(ProductionPortal\totpEnrollmentUri($setup['secret'],'Produktionsportal'.(!empty($design['company_name'])?' · '.$design['company_name']:''),$user['username'])) ?>" alt="QR-Code für die Einrichtung deiner Authenticator-App" referrerpolicy="no-referrer" hidden>
<noscript><p class="small mb-0">Ohne JavaScript kannst du den folgenden Schlüssel manuell in deiner Authenticator-App eintragen.</p></noscript><code class="text-break user-select-all"><?= e($setup['secret']) ?></code>
<label class="form-label">Aktueller Code<input name="code" class="form-control" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" required maxlength="6"></label><button class="btn btn-primary align-self-start">Authenticator aktivieren</button></form>
<?php elseif(!$totpActive): ?>
<details class="mb-3"><summary>Authenticator-App einrichten</summary><form method="post" class="vstack gap-2 mt-2"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="mfa_setup"><label>Aktuelles Passwort<input class="form-control" name="password" type="password" autocomplete="current-password" required maxlength="72"></label><button class="btn btn-outline-primary align-self-start">Einrichtung starten</button></form></details>
<?php else: ?><p class="small"><i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i>Authenticator-App eingerichtet</p><?php endif ?>
<h3 class="h6">Passkeys und Sicherheitsschlüssel</h3>
<?php if($keys && !$recentMfa): ?><form method="post" action="index.php?page=profile" class="mb-3"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><button class="btn btn-outline-secondary" type="button" data-passkey>Mit Passkey bestätigen</button><p class="small mt-2 mb-0" role="status" data-passkey-status></p></form><?php endif ?>
<?php foreach($keys as $key): ?><div class="d-flex justify-content-between gap-2 border-bottom py-2"><span><i class="bi bi-key-fill me-1" aria-hidden="true"></i><?= e($key['name']) ?></span><button class="btn btn-sm btn-outline-danger" data-open-dialog="key-<?= e($key['id']) ?>" type="button">Entfernen</button></div><?php endforeach ?>
<details class="my-3"><summary>Passkey hinzufügen</summary><form method="post" action="index.php?page=profile" class="vstack gap-2 mt-2" data-no-async><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="register" value="1"><label>Bezeichnung<input name="key_name" class="form-control" maxlength="80" value="Passkey"></label><label>Aktuelles Passwort<input class="form-control" name="password" type="password" autocomplete="current-password" maxlength="72"></label><button class="btn btn-outline-primary align-self-start" type="button" data-passkey>Passkey einrichten</button><p class="small mb-0" role="status" data-passkey-status></p><noscript>Für Passkeys ist JavaScript erforderlich. Die Authenticator-App funktioniert auch ohne JavaScript.</noscript></form></details>
<?php $operations=[];if($mfa)$operations[]=['mfa_recovery','Wiederherstellungscodes erneuern',null];if($totpActive)$operations[]=['mfa_disable','Authenticator entfernen',null];foreach($keys as $key)$operations[]=['passkey_delete','Passkey entfernen',$key['id']];foreach($operations as [$operation,$label,$keyId]): $dialog=$keyId?'key-'.$keyId:$operation; ?>
<?php if(!$keyId): ?><button class="btn btn-sm btn-outline-secondary me-2 mb-2" type="button" data-open-dialog="<?= e($dialog) ?>"><?= e($label) ?></button><?php endif ?>
<dialog class="account-dialog rounded-3 shadow" id="<?= e($dialog) ?>"><div class="d-flex justify-content-between border-bottom p-3"><h3 class="h5 mb-0"><?= e($label) ?></h3><button class="btn-close" type="button" data-close-dialog aria-label="Schließen"></button></div><form method="post" class="vstack gap-3 p-3"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="<?= e($operation) ?>"><?php if($keyId): ?><input type="hidden" name="key_id" value="<?= e($keyId) ?>"><?php endif ?><label>Aktuelles Passwort<input class="form-control" name="password" type="password" autocomplete="current-password" required maxlength="72"></label><label>Authenticator- oder Wiederherstellungscode<?= $recentMfa?' (optional nach eben bestätigter Anmeldung)':'' ?><input class="form-control" name="code" autocomplete="one-time-code" <?= $recentMfa?'':'required' ?> maxlength="40"></label><button class="btn btn-primary"><?= e($label) ?></button></form></dialog>
<?php endforeach ?>
</div></section>
<script src="passkeys.js" defer></script>
