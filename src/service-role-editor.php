<?php declare(strict_types=1);
$roleRows=[];$savedCatalog=$serviceRoles['catalog'][$clientId]??[];
foreach($savedCatalog as $value=>$label)$roleRows[]=[(string)$value,$label];
if($editing&&isset($_POST['role_rows_present'])&&is_array($_POST['role_values']??null)&&is_array($_POST['role_labels']??null)){
    $roleRows=[];
    foreach(array_slice($_POST['role_values'],0,50) as $i=>$value)$roleRows[]=[is_string($value)?$value:'',is_string($_POST['role_labels'][$i]??null)?$_POST['role_labels'][$i]:''];
}
$roleTransmission=$editing?isset($_POST['service_roles_enabled']):($serviceRoles['enabled'][$clientId]??false);
$renderRoleRow=static function(string $value,string $label,int $assigned,bool $saved):void { ?>
    <div class="border rounded p-3 vstack gap-2" data-role-row>
        <div class="d-flex align-items-start gap-2">
            <label class="form-label flex-grow-1 mb-0">Rollenname<input class="form-control" name="role_labels[]" value="<?= e($label) ?>" maxlength="120" placeholder="Zum Beispiel Redaktion" data-role-label></label>
            <button class="btn btn-outline-danger btn-sm flex-shrink-0" type="button" data-role-remove <?= $assigned?'disabled':'' ?> aria-label="Rolle entfernen"><i class="bi bi-trash-fill" aria-hidden="true"></i></button>
        </div>
        <details>
            <summary class="small text-body-secondary text-break">SAML-Kennung<?= $value!==''?': '.e($value):' · wird automatisch erstellt' ?></summary>
            <label class="form-label small d-block mt-2 mb-0">Kennung für die Zuordnung in der Anwendung<input class="form-control font-monospace" name="role_values[]" value="<?= e($value) ?>" maxlength="128" pattern="[A-Za-z0-9][A-Za-z0-9_.:\-]{0,127}" <?= $saved?'readonly':'' ?> data-role-value></label>
        </details>
        <?php if($assigned): ?><p class="small text-body-secondary mb-0"><?= $assigned ?> Zuweisung(en). Zum Entfernen zuerst die Nutzerzuweisungen aufheben und speichern.</p><?php endif ?>
    </div>
<?php }; ?>
<details <?= $roleRows||$editing?'open':'' ?> data-role-editor>
    <summary class="text-body-secondary">Dienstrollen (SAML)</summary>
    <div class="vstack gap-3 mt-2">
        <input type="hidden" name="role_catalog_present" value="1">
        <input type="hidden" name="role_rows_present" value="1">
        <label class="form-check"><input class="form-check-input" type="checkbox" name="service_roles_enabled" <?= $roleTransmission?'checked':'' ?>> Zentrale Rollen als urn:roles übertragen</label>
        <div class="vstack gap-2" data-role-list>
            <?php foreach($roleRows as [$value,$label]):
                $assigned=0;foreach($serviceRoles['assignments'][$clientId]??[] as $userRoles)if(in_array($value,$userRoles,true))$assigned++;
                $renderRoleRow($value,$label,$assigned,array_key_exists($value,$savedCatalog));
            endforeach ?>
        </div>
        <p class="small text-body-secondary mb-0" data-role-empty <?= $roleRows?'hidden':'' ?>>Noch keine Rollen angelegt. Füge zum Beispiel „Verwaltung“ oder „Redaktion“ hinzu.</p>
        <template data-role-template><?php $renderRoleRow('','',0,false); ?></template>
        <button class="btn btn-outline-primary align-self-start" type="button" data-role-add <?= count($roleRows)>=50?'disabled':'' ?>><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Rolle hinzufügen</button>
        <p class="small text-body-secondary mb-0">Neue Rollen mit dem Dienst speichern. Anschließend unter „Konten und Rollen zuweisen“ die gewünschten Personen auswählen. Namen kannst du jederzeit ändern; gespeicherte SAML-Kennungen bleiben erhalten. Höchstens 50 Rollen pro Dienst.</p>
        <p class="small text-body-secondary mb-0">Die Zielanwendung muss urn:roles ihren eigenen Rollen zuordnen. Dienstrollen sind unabhängig von der Portal-Administratorrolle und gelten nur mit persönlicher Dienstfreigabe.</p>
    </div>
</details>
