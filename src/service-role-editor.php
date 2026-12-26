<?php declare(strict_types=1);
$roleRows=[];$savedCatalog=$serviceRoles['catalog'][$clientId]??[];
foreach($savedCatalog as $value=>$label)$roleRows[]=[(string)$value,$label];
if($editing&&isset($_POST['role_rows_present'])&&is_array($_POST['role_values']??null)&&is_array($_POST['role_labels']??null)){
    $roleRows=[];
    foreach(array_slice($_POST['role_values'],0,50) as $i=>$value)$roleRows[]=[is_string($value)?$value:'',is_string($_POST['role_labels'][$i]??null)?$_POST['role_labels'][$i]:''];
}
$roleTransmission=$editing?isset($_POST['service_roles_enabled']):($serviceRoles['enabled'][$clientId]??false);
$renderRoleRow=static function(string $value,string $label,int $assigned,bool $saved):void { ?>
    <div class="portal-role-row" data-role-row>
        <label class="form-label mb-0"><span class="visually-hidden">Rollenname</span><input class="form-control form-control-sm" name="role_labels[]" value="<?= e($label) ?>" maxlength="120" placeholder="Rollenname" data-role-label></label>
        <details class="portal-role-key">
            <summary class="small text-body-secondary text-break" title="SAML-Kennung"><?= e($value!==''?$value:'Kennung · automatisch') ?></summary>
            <label class="form-label small d-block mt-1 mb-0"><span class="visually-hidden">SAML-Kennung</span><input class="form-control form-control-sm font-monospace" name="role_values[]" value="<?= e($value) ?>" maxlength="128" pattern="[A-Za-z0-9][A-Za-z0-9_.:\-]{0,127}" <?= $saved?'readonly':'' ?> data-role-value></label>
        </details>
        <span class="small text-body-secondary portal-role-usage" <?= $assigned?'title="'.(int)$assigned.' Zuweisung(en). Zum Entfernen zuerst die Nutzerzuweisungen aufheben und speichern."':'' ?>><?= $assigned?$assigned.'×':'' ?></span>
        <button class="btn btn-outline-danger btn-sm portal-role-remove" type="button" data-role-remove <?= $assigned?'disabled':'' ?> aria-label="Rolle entfernen"><i class="bi bi-trash-fill" aria-hidden="true"></i></button>
    </div>
<?php }; ?>
<details <?= $roleRows||$editing?'open':'' ?> data-role-editor>
    <summary class="text-body-secondary">Dienstrollen (SAML)</summary>
    <div class="vstack gap-2 mt-2">
        <input type="hidden" name="role_catalog_present" value="1">
        <input type="hidden" name="role_rows_present" value="1">
        <label class="form-check"><input class="form-check-input" type="checkbox" name="service_roles_enabled" <?= $roleTransmission?'checked':'' ?>> Zentrale Rollen als urn:roles übertragen</label>
        <div class="portal-role-list" data-role-list>
            <?php foreach($roleRows as [$value,$label]):
                $assigned=0;foreach($serviceRoles['assignments'][$clientId]??[] as $userRoles)if(in_array($value,$userRoles,true))$assigned++;
                $renderRoleRow($value,$label,$assigned,array_key_exists($value,$savedCatalog));
            endforeach ?>
        </div>
        <p class="small text-body-secondary mb-0" data-role-empty <?= $roleRows?'hidden':'' ?>>Noch keine Rollen angelegt. Füge zum Beispiel „Verwaltung“ oder „Redaktion“ hinzu.</p>
        <template data-role-template><?php $renderRoleRow('','',0,false); ?></template>
        <button class="btn btn-outline-primary align-self-start" type="button" data-role-add <?= count($roleRows)>=50?'disabled':'' ?>><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Rolle hinzufügen</button>
        <p class="small text-body-secondary mb-0">Neue Rollen speichern, danach den Konten zuweisen. Namen sind änderbar; SAML-Kennungen bleiben erhalten. Zugewiesene Rollen zuerst von den Konten entfernen.</p>
    </div>
</details>
