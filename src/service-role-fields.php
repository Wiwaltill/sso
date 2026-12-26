<?php declare(strict_types=1);
// Shared multi-select dropdown; grant and role values remain separate form fields.
if($roleCatalog):
$selectedLabels=[];foreach($roleCatalog as $roleValue=>$roleLabel)if(in_array((string)$roleValue,$roleSelected,true))$selectedLabels[]=$roleLabel;
?>
<details class="portal-role-picker" data-role-picker <?= !empty($roleGranted)?'':'hidden' ?>>
    <summary class="form-select form-select-sm" aria-label="Dienstrollen auswählen" aria-expanded="false"><span data-role-caption><?= e(count($selectedLabels)>1?count($selectedLabels).' Rollen':($selectedLabels[0]??'Rollen auswählen')) ?></span></summary>
    <div class="dropdown-menu shadow-sm portal-role-options" role="group" aria-label="Verfügbare Dienstrollen">
        <?php foreach($roleCatalog as $roleValue=>$roleLabel): ?>
            <label class="form-check text-break mb-2"><input class="form-check-input" type="checkbox" name="<?= e($rolePrefix) ?>[]" value="<?= e((string)$roleValue) ?>" <?= in_array((string)$roleValue,$roleSelected,true)?'checked':'' ?> <?= !empty($roleGranted)?'':'disabled' ?> data-role-label="<?= e($roleLabel) ?>"<?= isset($roleTool)?' data-role-tool="'.e($roleTool).'"':'' ?>> <?= e($roleLabel) ?> <small class="d-block text-body-secondary"><?= e((string)$roleValue) ?></small></label>
        <?php endforeach ?>
        <p class="small text-body-secondary mb-0"><?= $roleEnabled?'Mehrere Rollen möglich. Gilt bei der nächsten SAML-Anmeldung.':'Übertragung für diesen Dienst deaktiviert.' ?></p>
    </div>
</details>
<?php endif ?>
