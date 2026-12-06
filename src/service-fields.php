<?php
declare(strict_types=1);

$serviceValue = static function (string $field) use ($service, $editing): string {
    return $editing && is_string($_POST[$field] ?? null) ? $_POST[$field] : ($service[$field] ?? '');
};
?>
<?php if ($editing): ?><div class="alert alert-danger mb-0" role="alert"><?= e($error) ?></div><?php endif ?>
<label class="form-label mb-0">Name
    <input class="form-control" name="name" maxlength="80" required value="<?= e($serviceValue('name')) ?>">
</label>
<label class="form-label mb-0">Beschreibung
    <input class="form-control" name="description" maxlength="240" value="<?= e($serviceValue('description')) ?>">
</label>
<label class="form-label mb-0"><?= $callback ? 'Startadresse (optional)' : 'HTTPS-Adresse' ?>
    <input class="form-control" type="url" name="url" maxlength="2048" <?= $callback ? '' : 'required' ?>
           placeholder="<?= e($callback ?? 'https://…') ?>" value="<?= e($serviceValue('url')) ?>">
    <?php if ($callback): ?><small class="text-body-secondary">Bei leerem Feld öffnet die Kachel die SSO-Rücksprungadresse.</small><?php endif ?>
</label>
<?php
$icons = ['' => ['Standard', ProductionPortal\serviceIconOptions()[$defaultIcon][1]]] + ProductionPortal\serviceIconOptions();
$selected = $serviceValue('icon');
if (!isset($icons[$selected])) {
    $selected = '';
}
?>
<details class="service-icon-picker" data-service-icon-picker>
    <summary class="form-control">
        <span class="service-font-icon" data-icon-preview aria-hidden="true">&#<?= $icons[$selected][1] ?>;</span>
        <span>Dienstsymbol</span>
        <span class="text-body-secondary ms-auto" data-icon-label><?= e($icons[$selected][0]) ?></span>
        <svg class="service-icon" viewBox="0 0 16 16" fill="none" stroke="currentColor" aria-hidden="true"><path d="m3 6 5 5 5-5"/></svg>
    </summary>
    <fieldset class="service-icon-grid border rounded p-2 mt-2">
        <legend class="visually-hidden">Dienstsymbol auswählen</legend>
        <?php foreach ($icons as $key => [$label, $glyph]): ?>
            <label class="service-icon-option">
                <input class="visually-hidden" type="radio" name="icon" value="<?= e($key) ?>" <?= $selected === $key ? 'checked' : '' ?>>
                <span class="service-icon-tile">
                    <span class="service-font-icon" aria-hidden="true">&#<?= $glyph ?>;</span>
                    <span data-icon-name><?= e($label) ?></span>
                </span>
            </label>
        <?php endforeach ?>
    </fieldset>
</details>
