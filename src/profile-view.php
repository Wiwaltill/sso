<?php declare(strict_types=1);require_once __DIR__.'/AccountUi.php'; ?>
<div class="suite-profile"><div class="mb-3">
    <?php PortalSuiteUi\AccountUi::profileHeader(['name'=>profileName($user),'username'=>$user['username'],'email'=>$user['email'],'avatar'=>!empty($user['avatar_type'])?'avatar.php?id='.(int)$user['id']:'','role'=>$user['admin']?'Admin':'Nutzer','sso'=>false]); ?>
    <button class="btn btn-outline-primary" type="button" data-open-dialog="password-dialog">
        <i class="bi bi-key-fill service-icon" aria-hidden="true"></i>
        Passwort ändern
    </button>
</div>
<section class="card suite-profile-card">
    <div class="card-body p-4">
        <form method="post" action="?page=profile" enctype="multipart/form-data" class="vstack gap-3">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="profile">
            <div class="d-flex align-items-center flex-wrap gap-3">
                <div>
                    <?php profileAvatar($user, true); ?>
                    <?php if (!empty($user['avatar_type'])): ?>
                        <button class="btn btn-sm btn-link text-danger d-block px-0 mt-1" type="submit" form="remove-avatar-form"><i class="bi bi-trash-fill service-icon me-1" aria-hidden="true"></i>Bild löschen</button>
                    <?php endif ?>
                </div>
                <label class="form-label mb-0">Neues Profilbild
                    <input class="form-control" type="file" name="avatar" accept="image/jpeg,image/png,image/webp">
                    <small class="text-body-secondary">JPG, PNG oder WebP · maximal 5 MB</small>
                </label>
            </div>
            <div class="row g-3">
                <label class="col-sm-6 form-label mb-0">Vorname
                    <input class="form-control" name="first_name" maxlength="120" autocomplete="given-name" value="<?= e($user['first_name'] ?? '') ?>">
                </label>
                <label class="col-sm-6 form-label mb-0">Nachname
                    <input class="form-control" name="last_name" maxlength="120" autocomplete="family-name" value="<?= e($user['last_name'] ?? '') ?>">
                </label>
            </div>
            <label class="form-label mb-0">Benutzername
                <input class="form-control" value="<?= e($user['username']) ?>" autocomplete="username" readonly>
            </label>
            <label class="form-label mb-0">E-Mail für die Passwortzurücksetzung
                <input class="form-control" type="email" name="email" maxlength="254" autocomplete="email" value="<?= e($user['email'] ?? '') ?>">
            </label>
            <label class="form-label mb-0">Aktuelles Passwort (nur bei Änderung der E-Mail-Adresse)
                <input class="form-control" type="password" name="email_password" autocomplete="current-password" maxlength="72">
            </label>
            <button class="btn btn-primary align-self-start"><i class="bi bi-floppy-fill service-icon me-1" aria-hidden="true"></i>Profil speichern</button>
        </form>
    </div>
</section>
<?php if (!empty($user['avatar_type'])): ?>
    <form method="post" action="?page=profile" id="remove-avatar-form">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="remove_avatar">
    </form>
<?php endif ?>
<dialog class="account-dialog rounded-3 shadow" id="password-dialog" aria-labelledby="password-title" <?= $error && ($_POST['action'] ?? '') === 'password' ? 'data-reopen' : '' ?>>
    <div class="d-flex justify-content-between align-items-center border-bottom p-3">
        <h2 class="h5 mb-0" id="password-title">Passwort ändern</h2>
        <button class="btn-close" type="button" aria-label="Schließen" data-close-dialog></button>
    </div>
    <form method="post" action="?page=profile" class="vstack gap-3 p-3">
        <?php if ($error && ($_POST['action'] ?? '') === 'password'): ?><p class="alert alert-danger mb-0" role="alert"><?= e($error) ?></p><?php endif ?>
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="password">
        <label class="form-label mb-0">Aktuelles Passwort
            <input class="form-control" type="password" name="current_password" maxlength="72" autocomplete="current-password" required>
        </label>
        <label class="form-label mb-0">Neues Passwort
            <input class="form-control" type="password" name="new_password" minlength="12" maxlength="72" autocomplete="new-password" required>
        </label>
        <label class="form-label mb-0">Neues Passwort wiederholen
            <input class="form-control" type="password" name="new_password_repeat" minlength="12" maxlength="72" autocomplete="new-password" required>
        </label>
        <button class="btn btn-primary align-self-end"><i class="bi bi-floppy-fill service-icon me-1" aria-hidden="true"></i>Passwort speichern</button>
    </form>
</dialog>

<?php require __DIR__.'/mfa-profile-view.php'; ?>

</div>
