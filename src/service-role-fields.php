<?php declare(strict_types=1);
// Caller supplies a trusted field prefix, the service catalog and selected values.
if($roleCatalog): ?>
<details class="ms-4 mb-2 text-break" open>
    <summary class="small text-body-secondary">Dienstrollen<?= $roleEnabled?'':' · Übertragung deaktiviert' ?></summary>
    <div class="mt-2">
        <?php foreach($roleCatalog as $roleValue=>$roleLabel): ?>
            <label class="form-check text-break"><input class="form-check-input" type="checkbox" name="<?= e($rolePrefix) ?>[]" value="<?= e((string)$roleValue) ?>" <?= in_array((string)$roleValue,$roleSelected,true)?'checked':'' ?><?= isset($roleTool)?' data-role-tool="'.e($roleTool).'"':'' ?>> <?= e($roleLabel) ?> <small class="text-body-secondary">(<?= e((string)$roleValue) ?>)</small></label>
        <?php endforeach ?>
        <p class="small text-body-secondary mb-0">Rollen gelten nur mit Dienstfreigabe und werden bei der nächsten SAML-Anmeldung übertragen.</p>
    </div>
</details>
<?php endif ?>
