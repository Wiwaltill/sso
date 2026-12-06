<?php declare(strict_types=1); ?>
<section id="connected-services" class="card shadow-sm mb-4 settings-anchor">
    <div class="card-body p-4">
        <h2 class="h5">Dienste koppeln</h2>
        <p class="text-body-secondary">Kopiere die Rücksprungadresse aus den SSO-Einstellungen des Dienstes. Lege den Dienst hier an und trage die ausgegebenen Kopplungsdaten in dessen Oberfläche ein.</p>
        <?php $pairing = $_SESSION['pairing'] ?? null; unset($_SESSION['pairing']); ?>
        <?php if ($pairing): ?>
            <div class="alert alert-success">
                <h3 class="h6">Kopplungsdaten</h3>
                <?php foreach (['Portal-Adresse' => $config['portal_url'], 'Dienst-ID' => $pairing['id'], 'Kopplungsschlüssel' => $pairing['secret']] as $label => $value): ?>
                    <label class="form-label d-block"><?= e($label) ?>
                        <input class="form-control font-monospace" value="<?= e($value) ?>" readonly autocomplete="off">
                    </label>
                <?php endforeach ?>
                <small>Der Schlüssel wird einmal angezeigt. Falls nötig, kannst du ihn ersetzen.</small>
            </div>
        <?php endif ?>
        <div class="vstack gap-2">
            <?php foreach (array_merge($managedClients, [null]) as $service): ?>
                <?php
                $clientId = $service['id'] ?? '';
                $callback = null;
                $defaultIcon = 'globe';
                $editing = $error !== null && ($_POST['action'] ?? '') === 'client_save'
                    && ($_POST['client_id'] ?? null) === $clientId;
                $chosenUsers = $editing && is_array($_POST['users'] ?? null)
                    ? $_POST['users']
                    : ($clientAccess[$clientId] ?? []);
                $chosenUsers = array_map('strval', array_filter($chosenUsers, 'is_scalar'));
                ?>
                <details class="border rounded p-3" <?= $editing ? 'open' : '' ?>>
                    <summary class="fw-semibold"><?= e($service['name'] ?? 'SSO-Dienst hinzufügen') ?><?php if ($service): ?> <span class="fw-normal text-body-secondary small">· Bearbeiten</span><?php endif ?></summary>
                    <form method="post" action="?page=system#connected-services" class="vstack gap-3 mt-3">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="client_id" value="<?= e($clientId) ?>">
                        <?php require __DIR__ . '/service-fields.php'; ?>
                        <label class="form-label mb-0">HTTPS-Rücksprungadresse
                            <input class="form-control" type="url" name="callback" maxlength="2048" required value="<?= e($serviceValue('callback')) ?>">
                        </label>
                        <fieldset>
                            <legend class="h6">Freigegebene Konten</legend>
                            <?php foreach ($pairingUsers as $account): ?>
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" name="users[]" value="<?= (int) $account['id'] ?>"
                                        <?= in_array((string) $account['id'], $chosenUsers, true) ? 'checked' : '' ?>>
                                    <?= e($account['username']) ?> · ID <?= (int) $account['id'] ?>
                                </label>
                            <?php endforeach ?>
                        </fieldset>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-primary" name="action" value="client_save"><?= $service ? 'Speichern' : 'Dienst anlegen' ?></button>
                            <?php if ($service): ?>
                                <button class="btn btn-outline-secondary" name="action" value="client_rotate" formnovalidate data-rotate-service>Schlüssel ersetzen</button>
                                <button class="btn btn-outline-danger" name="action" value="client_delete" formnovalidate data-remove-service>Dienst entfernen</button>
                            <?php endif ?>
                        </div>
                    </form>
                </details>
            <?php endforeach ?>
        </div>
    </div>
</section>
