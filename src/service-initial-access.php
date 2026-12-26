<?php declare(strict_types=1); ?>
<?php $initialSelected=$editing&&isset($_POST['initial_access_present'])?(is_array($_POST['initial_users']??null)?array_filter($_POST['initial_users'],'is_string'):[]):($selectedServiceUsers??[]); ?>
<input type="hidden" name="initial_access_present" value="1">
<?php if(isset($roleServiceId)): ?><input type="hidden" name="role_assignments_present" value="1"><?php endif ?>
<fieldset>
    <legend class="h6"><?= isset($roleServiceId)?'Konten und Rollen zuweisen':'Freigegebene Konten' ?></legend>
    <p class="small text-body-secondary">Wähle die Personen, die den Dienst sehen dürfen. Auch dein Admin-Konto benötigt eine Freigabe. Die Auswahl wird zusammen mit dem Dienst gespeichert und kann auch unter Team → Freigegebene Konten geändert werden.</p>
    <?php foreach($pairingUsers as $account): ?>
        <div class="portal-access-row" data-role-access>
        <label class="form-check mb-0"><input class="form-check-input" type="checkbox" data-service-grant name="initial_users[]" value="<?= (int)$account['id'] ?>" <?= in_array((string)$account['id'],$initialSelected,true)?'checked':'' ?>> <?= e(profileName($account)) ?> · <?= e($account['username']) ?></label>
        <?php if(isset($roleServiceId)){
            $roleGranted=in_array((string)$account['id'],$initialSelected,true);
            $roleCatalog=$serviceRoles['catalog'][$roleServiceId]??[];$roleEnabled=$serviceRoles['enabled'][$roleServiceId]??false;
            $rolePrefix='service_roles['.$account['id'].']';
            $roleSelected=$editing&&isset($_POST['role_assignments_present'])?($_POST['service_roles'][$account['id']]??[]):($serviceRoles['assignments'][$roleServiceId][$account['id']]??[]);
            $roleSelected=is_array($roleSelected)?$roleSelected:[];
            require __DIR__.'/service-role-fields.php';
        } ?>
        </div>
    <?php endforeach ?>
</fieldset>
