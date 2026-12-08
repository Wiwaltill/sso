<?php declare(strict_types=1); $mail = ProductionPortal\mailSettings($db); ?>
<section id="email" class="card shadow-sm mb-4 settings-anchor">
<div class="card-body p-4">
    <h2 class="h5">E-Mail-Versand</h2>
    <p class="text-body-secondary">Über dieses Postfach versendet das Portal Einladungen und Links zum Zurücksetzen des Passworts.</p>
    <form method="post" action="?page=system#email" class="vstack gap-3">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <label class="form-label mb-0">SMTP-Server<input class="form-control" name="mail_host" maxlength="253" required value="<?= e($mail['host']) ?>" placeholder="smtp.example.org"></label>
        <div class="row g-3">
            <label class="col-sm-6 form-label mb-0">Port<input class="form-control" type="number" name="mail_port" min="1" max="65535" required value="<?= (int) $mail['port'] ?>"></label>
            <label class="col-sm-6 form-label mb-0">Verschlüsselung<select class="form-select" name="mail_security"><option value="tls" <?= $mail['security']==='tls'?'selected':'' ?>>STARTTLS (meist Port 587)</option><option value="ssl" <?= $mail['security']==='ssl'?'selected':'' ?>>TLS (meist Port 465)</option></select></label>
        </div>
        <label class="form-label mb-0">SMTP-Benutzername<input class="form-control" name="mail_username" maxlength="254" required autocomplete="off" value="<?= e($mail['username']) ?>"></label>
        <label class="form-label mb-0">SMTP-Passwort<input class="form-control" type="password" name="mail_password" maxlength="2048" autocomplete="new-password" <?= $mail['password']===''?'required':'' ?>><small class="text-body-secondary">Leer lassen, um das gespeicherte Passwort beizubehalten. Es wird nicht angezeigt.</small></label>
        <label class="form-label mb-0">Absenderadresse<input class="form-control" type="email" name="mail_from" maxlength="254" required value="<?= e($mail['from']) ?>"></label>
        <label class="form-label mb-0">Absendername<input class="form-control" name="mail_name" maxlength="120" value="<?= e($mail['name']) ?>"></label>
        <button class="btn btn-primary align-self-start" name="action" value="mail_settings"><i class="bi bi-floppy-fill me-1" aria-hidden="true"></i>E-Mail-Einstellungen speichern</button>
    </form>
    <form method="post" action="?page=system#email" class="mt-3">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <button class="btn btn-outline-secondary" name="action" value="mail_test"><i class="bi bi-envelope-fill me-1" aria-hidden="true"></i>Testmail an meine Profiladresse senden</button>
    </form>
</div>
</section>
