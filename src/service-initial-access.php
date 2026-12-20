<?php declare(strict_types=1); ?>
<?php $initialSelected=$editing&&isset($_POST['initial_access_present'])?(is_array($_POST['initial_users']??null)?array_filter($_POST['initial_users'],'is_string'):[]):($selectedServiceUsers??[]); ?>
<input type="hidden" name="initial_access_present" value="1">
<fieldset>
    <legend class="h6">Freigegebene Konten</legend>
    <p class="small text-body-secondary">Wähle die Personen, die den Dienst sehen dürfen. Auch dein Admin-Konto benötigt eine Freigabe. Die Auswahl wird zusammen mit dem Dienst gespeichert und kann auch unter Team → Freigegebene Konten geändert werden.</p>
    <?php foreach($pairingUsers as $account): ?>
        <label class="form-check"><input class="form-check-input" type="checkbox" name="initial_users[]" value="<?= (int)$account['id'] ?>" <?= in_array((string)$account['id'],$initialSelected,true)?'checked':'' ?>> <?= e(profileName($account)) ?> · <?= e($account['username']) ?></label>
    <?php endforeach ?>
</fieldset>
