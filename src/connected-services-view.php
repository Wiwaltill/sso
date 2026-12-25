<?php declare(strict_types=1); ?>
<section id="connected-services" class="card shadow-sm mb-4 settings-anchor">
    <div class="card-body p-4">
        <h2 class="h5">Dienste koppeln</h2>
        <p class="text-body-secondary">Trage die HTTPS-Startadresse des Dienstes ein und übernimm anschließend die Kopplungsdaten in dessen SSO-Einstellungen. Kontofreigaben kannst du hier beim Anlegen und Bearbeiten ändern oder unter <a href="?page=team#service-access">Team</a>.</p>
        <p>SAML 2.0: <a href="<?= e(ProductionPortal\withQuery($config['portal_url'],['saml'=>'metadata'])) ?>" target="_blank" rel="noopener noreferrer">IdP-Metadaten öffnen</a>. Für Portal-Tools bleiben die bisherigen Kopplungsdaten gültig. SAML benötigt PHP 8.3+, OpenSSL, DOM und zlib.</p>
        <?php if(ProductionPortal\samlAvailable()): $samlCertInfo=ProductionPortal\samlCertificateInfo($db); ?>
        <p class="small <?= ($samlCertInfo['expires']??0)<time()+30*86400?'text-danger':'text-body-secondary' ?>">SAML-Signaturzertifikat gültig bis <?= e(gmdate('d.m.Y',(int)$samlCertInfo['expires'])) ?>. Der private Schlüssel bleibt in der Portal-Datenbank.</p>
        <form method="post" action="?page=system#connected-services" class="mb-3">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="saml_rotate"><input type="hidden" name="confirm_saml_rotate" value="0">
            <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-key-fill me-1" aria-hidden="true"></i>SAML-Zertifikat ersetzen</button>
        </form>
        <?php else: ?><p class="text-warning">SAML ist mit den vorhandenen PHP-Erweiterungen oder der PHP-Version nicht verfügbar.</p><?php endif ?>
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
                <div class="mt-2"><a class="alert-link" href="?page=team&amp;access=<?= e($pairing['id']) ?>#service-access">Konten für diesen Dienst freigeben</a></div>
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
                if ($service && $service['callback'] === ProductionPortal\defaultServiceCallback($service['url'])) {
                    $service['callback'] = '';
                }
                $callbackOverride = $editing && is_string($_POST['callback'] ?? null)
                    ? $_POST['callback'] : ($service['callback'] ?? '');
                ?>
                <details class="border rounded p-3" <?= $editing ? 'open' : '' ?>>
                    <summary class="fw-semibold"><?= e($service['name'] ?? 'SSO-Dienst hinzufügen') ?><?php if ($service): ?>
                        <span class="badge <?= $service['confirmed_at'] !== null ? 'text-bg-success' : 'text-bg-secondary' ?> ms-1"><?= $service['confirmed_at'] !== null ? 'Gekoppelt' : 'Kopplung ausstehend' ?></span>
                        <span class="fw-normal text-body-secondary small">· Bearbeiten</span>
                    <?php endif ?></summary>
                    <form method="post" action="?page=system#connected-services" class="vstack gap-3 mt-3">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="client_id" value="<?= e($clientId) ?>">
                        <?php require __DIR__ . '/service-fields.php'; ?>
                        <?php $selectedServiceUsers=$service?array_map('strval',$clientAccess[$clientId]??[]):[]; require __DIR__.'/service-initial-access.php'; ?>
                        <details <?= $callbackOverride !== '' ? 'open' : '' ?>>
                            <summary class="text-body-secondary">Abweichende Rücksprungadresse</summary>
                            <label class="form-label mt-2 mb-0">HTTPS-Rücksprungadresse
                                <input class="form-control" type="url" name="callback" maxlength="2048" placeholder="Automatisch" value="<?= e($callbackOverride) ?>">
                                <small class="text-body-secondary">Standardmäßig hängt das Portal /portal-login an die Startadresse an.</small>
                            </label>
                        </details>
                        <details><summary class="text-body-secondary">SAML für externe Anwendungen</summary>
                            <label class="form-label mt-2 d-block">SP-Entity-ID<input class="form-control" name="saml_entity_id" maxlength="2048" value="<?= e($editing ? (string)($_POST['saml_entity_id']??'') : ($service['saml_entity_id']??'')) ?>" placeholder="Automatisch: eindeutige Dienstkennung"></label>
                            <small class="text-body-secondary">Die HTTPS-Rücksprungadresse ist die ACS-URL (HTTP-POST). NameID ist die stabile Portal-ID. Persönliche Freigaben gelten auch für SAML.</small>
                        </details>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-primary" name="action" value="client_save"><i class="bi bi-<?= $service ? 'floppy-fill' : 'plus-lg' ?> service-icon me-1" aria-hidden="true"></i><?= $service ? 'Speichern' : 'Dienst anlegen' ?></button>
                            <?php if ($service): ?>
                                <button class="btn btn-outline-secondary" name="action" value="client_rotate" formnovalidate data-rotate-service><i class="bi bi-key-fill service-icon me-1" aria-hidden="true"></i>Schlüssel ersetzen</button>
                                <button class="btn btn-outline-danger" name="action" value="client_delete" formnovalidate data-remove-service><i class="bi bi-trash-fill service-icon me-1" aria-hidden="true"></i>Dienst entfernen</button>
                            <?php endif ?>
                        </div>
                    </form>
                </details>
            <?php endforeach ?>
        </div>
    </div>
</section>
