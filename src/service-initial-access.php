<?php declare(strict_types=1); ?>
<?php $initialSelected=$editing&&is_array($_POST['initial_users']??null)?array_filter($_POST['initial_users'],'is_string'):[]; ?>
<input type="hidden" name="initial_access_present" value="1">
<fieldset>
    <legend class="h6">Direkt für Konten freigeben</legend>
    <p class="small text-body-secondary">Wähle die Personen, die den Dienst sehen dürfen. Auch dein Admin-Konto benötigt eine Freigabe. Später änderst du die Auswahl unter Team → Freigegebene Konten.</p>
    <?php foreach($pairingUsers as $account): ?>
        <label class="form-check"><input class="form-check-input" type="checkbox" name="initial_users[]" value="<?= (int)$account['id'] ?>" <?= in_array((string)$account['id'],$initialSelected,true)?'checked':'' ?>> <?= e(profileName($account)) ?> · <?= e($account['username']) ?></label>
    <?php endforeach ?>
</fieldset>
