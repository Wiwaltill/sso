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
