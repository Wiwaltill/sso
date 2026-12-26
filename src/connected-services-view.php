<?php declare(strict_types=1); ?>
<section id="connected-services" class="card shadow-sm mb-4 settings-anchor">
    <div class="card-body p-4">
        <h2 class="h5">Dienste koppeln</h2>
        <p class="text-body-secondary">Unsere Tools richten die Verbindung unter „Portal verbinden“ geführt ein: Portal-Adresse eingeben und hier bestätigen. Externe SAML-Dienste kannst du unten über ihre Metadaten hinzufügen. Die manuelle Kopplung bleibt verfügbar. Kontofreigaben kannst du hier beim Anlegen und Bearbeiten ändern oder unter <a href="?page=team#service-access">Team</a>.</p>
        <p>SAML 2.0: <a href="<?= e(ProductionPortal\withQuery($config['portal_url'],['saml'=>'metadata'])) ?>" target="_blank" rel="noopener noreferrer">IdP-Metadaten öffnen</a>. Für Portal-Tools bleiben die bisherigen Kopplungsdaten gültig. SAML benötigt PHP 8.3+, OpenSSL, DOM und zlib.</p>
        <?php if(ProductionPortal\samlAvailable()): $samlCertInfo=ProductionPortal\samlCertificateInfo($db); ?>
        <?php $samlIdpFields=[
            'saml-idp-entity'=>['IdP Entity-ID',ProductionPortal\httpsUrl($config['portal_url'])],
            'saml-idp-sso'=>['SSO-Adresse',ProductionPortal\withQuery($config['portal_url'],['saml'=>'sso'])],
            'saml-idp-slo'=>['SAML-Abmeldeadresse (SLO)',ProductionPortal\withQuery($config['portal_url'],['saml'=>'slo'])],
            'saml-idp-certificate'=>['X.509-Zertifikat',(string)$db->query('SELECT certificate FROM portal_saml_key WHERE id=1')->fetchColumn()],
        ]; ?>
        <button class="btn btn-outline-secondary mb-3" type="button" data-open-dialog="saml-idp-dialog"><i class="bi bi-key-fill me-1" aria-hidden="true"></i>IdP-Verbindungsdaten anzeigen</button>
        <dialog class="account-dialog portal-idp-dialog shadow" id="saml-idp-dialog" aria-labelledby="saml-idp-dialog-title">
            <div class="d-flex justify-content-between align-items-center gap-3 border-bottom p-3">
                <h2 class="h5 mb-0" id="saml-idp-dialog-title">IdP-Verbindungsdaten</h2>
                <button class="btn-close flex-shrink-0" type="button" aria-label="Schließen" data-close-dialog></button>
            </div>
            <div class="p-3 vstack gap-3" aria-label="IdP-Verbindungsdaten">
            <?php foreach($samlIdpFields as $fieldId=>[$fieldLabel,$fieldValue]): ?>
                <div>
                    <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                        <label class="form-label flex-grow-1 mb-0" for="<?= e($fieldId) ?>"><?= e($fieldLabel) ?></label>
                        <button class="btn btn-sm btn-outline-secondary" type="button" data-copy-target="<?= e($fieldId) ?>" data-copy-label="<?= e($fieldLabel) ?>" aria-label="<?= e($fieldLabel) ?> kopieren"><i class="bi bi-clipboard-fill me-1" aria-hidden="true"></i>Kopieren</button>
                    </div>
                    <?php if($fieldId==='saml-idp-certificate'): ?>
                        <textarea class="form-control font-monospace" id="<?= e($fieldId) ?>" rows="6" readonly spellcheck="false" aria-describedby="saml-public-certificate-note"><?= e($fieldValue) ?></textarea>
                    <?php else: ?>
                        <input class="form-control" id="<?= e($fieldId) ?>" value="<?= e($fieldValue) ?>" readonly spellcheck="false">
                    <?php endif ?>
                </div>
            <?php endforeach ?>
            <p class="small text-body-secondary mb-0" id="saml-public-certificate-note">Öffentliches Signaturzertifikat im PEM-Format, direkt für WordPress und andere SAML-Anwendungen kopierbar.</p>
        <p class="small <?= ($samlCertInfo['expires']??0)<time()+30*86400?'text-danger':'text-body-secondary' ?>">SAML-Signaturzertifikat gültig bis <?= e(gmdate('d.m.Y',(int)$samlCertInfo['expires'])) ?>. Der private Schlüssel bleibt in der Portal-Datenbank.</p>
        <form method="post" action="?page=system#connected-services" class="mb-3">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="saml_rotate"><input type="hidden" name="confirm_saml_rotate" value="0">
            <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-key-fill me-1" aria-hidden="true"></i>SAML-Zertifikat ersetzen</button>
        </form>
            </div>
        </dialog>
        <?php else: ?><p class="text-warning">SAML ist mit den vorhandenen PHP-Erweiterungen oder der PHP-Version nicht verfügbar.</p><?php endif ?>
        <form method="post" action="?page=system#connected-services" class="border rounded p-3 mb-3 vstack gap-2">
            <h3 class="h6">Unser Tool automatisch verbinden</h3>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <label class="form-label">Startadresse des Tools<input class="form-control" type="url" name="tool_url" required maxlength="2048" placeholder="https://tool.example.org/"></label>
            <button class="btn btn-primary align-self-start" name="action" value="tool_discover">Tool erkennen</button>
            <div data-tool-preview aria-live="polite"><?php if(isset($_SESSION['tool_setup_url'])): ?><a class="btn btn-outline-primary" href="<?= e($_SESSION['tool_setup_url']) ?>" target="_blank" rel="noopener noreferrer">Einrichtung im Tool fortsetzen</a><?php unset($_SESSION['tool_setup_url']);endif ?></div>
        </form>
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
                        <span class="badge <?= $service['confirmed_at'] !== null ? 'text-bg-success' : 'text-bg-secondary' ?> ms-1"><?= empty($service['api_enabled']) ? 'Externer SAML-Dienst' : ($service['confirmed_at'] !== null ? 'Gekoppelt' : 'Kopplung ausstehend') ?></span>
                        <span class="fw-normal text-body-secondary small">· Bearbeiten</span>
                    <?php endif ?></summary>
                    <form method="post" action="?page=system#connected-services" class="vstack gap-3 mt-3">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="client_id" value="<?= e($clientId) ?>">
                        <?php require __DIR__ . '/service-fields.php'; ?>
                        <?php require __DIR__.'/service-role-editor.php'; ?>
                        <?php $roleServiceId=$clientId; $selectedServiceUsers=$service?array_map('strval',$clientAccess[$clientId]??[]):[]; require __DIR__.'/service-initial-access.php'; unset($roleServiceId); ?>
                        <details <?= $callbackOverride !== '' ? 'open' : '' ?>>
                            <summary class="text-body-secondary">Abweichende Rücksprungadresse</summary>
                            <label class="form-label mt-2 mb-0">HTTPS-Rücksprungadresse
                                <input class="form-control" type="url" name="callback" maxlength="2048" placeholder="Automatisch" value="<?= e($callbackOverride) ?>">
                                <small class="text-body-secondary">Standardmäßig hängt das Portal /portal-login an die Startadresse an. Im reinen SAML-Modus sind feste URL-Parameter erlaubt; die vollständige ACS-Adresse wird exakt registriert.</small>
                            </label>
                        </details>
                        <details><summary class="text-body-secondary">SAML für externe Anwendungen · Metadaten importieren</summary>
                            <?php $logoutService=$service?ProductionPortal\samlLogoutService($db,$clientId):null; ?>
                            <p class="small text-body-secondary mt-2"><?= $logoutService&&$logoutService['endpoints']?'Zentrale SAML-Abmeldung eingerichtet.':'Zentrale SAML-Abmeldung noch nicht eingerichtet. Single Logout im Dienst aktivieren, seine Metadaten erneut importieren und speichern.' ?></p>
                            <div class="vstack gap-2 mt-2" data-metadata-import>
                                <label class="form-label">Metadaten-Adresse<input class="form-control" type="url" name="metadata_url" maxlength="2048" placeholder="https://service.example.org/saml/metadata"></label>
                                <label class="form-label">Oder Metadaten-XML einfügen<textarea class="form-control font-monospace" name="metadata_xml" rows="3" maxlength="1048576"></textarea></label>
                                <button class="btn btn-outline-secondary align-self-start" name="action" value="metadata_import" formnovalidate>Metadaten laden und prüfen</button>
                                <div data-metadata-preview aria-live="polite"></div>
                            </div>
                            <label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="external_saml" <?= ($editing ? isset($_POST['external_saml']) : ($service && empty($service['api_enabled'])))?'checked':'' ?>> Reiner SAML-Dienst ohne Portal-API und Kopplungsschlüssel</label>
                            <label class="form-label mt-2 d-block">SP-Entity-ID<input class="form-control" name="saml_entity_id" maxlength="2048" value="<?= e($editing ? (string)($_POST['saml_entity_id']??'') : ($service['saml_entity_id']??'')) ?>" placeholder="Automatisch: eindeutige Dienstkennung"></label>
                            <small class="text-body-secondary">Die HTTPS-Rücksprungadresse ist die ACS-URL (HTTP-POST). NameID ist die stabile Portal-ID. Persönliche Freigaben gelten auch für SAML.</small>
                        </details>
                        <?php
                        $spEncryption=$service?ProductionPortal\samlEncryptionSettings($db,$clientId):['enabled'=>0,'certificate'=>''];
                        $encryptEnabled=$editing&&isset($_POST['saml_encryption_present'])?isset($_POST['saml_encrypt']):(bool)$spEncryption['enabled'];
                        $spCertificate=$editing&&is_string($_POST['saml_sp_certificate']??null)?$_POST['saml_sp_certificate']:$spEncryption['certificate'];
                        ?>
                        <details data-saml-encryption <?= $encryptEnabled?'open':'' ?>>
                            <summary class="text-body-secondary">SAML-Assertion verschlüsseln</summary>
                            <div class="vstack gap-2 mt-2">
                                <input type="hidden" name="saml_encryption_present" value="1">
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="saml_encrypt" <?= $encryptEnabled?'checked':'' ?>> Assertions für diesen Dienst verschlüsseln</label>
                                <label class="form-label">Öffentliches Verschlüsselungszertifikat des Dienstes<textarea class="form-control font-monospace" name="saml_sp_certificate" rows="5" maxlength="32768" spellcheck="false" placeholder="-----BEGIN CERTIFICATE-----"><?= e($spCertificate) ?></textarea></label>
                                <p class="small text-body-secondary mb-0">Aus den SP-Metadaten übernehmen oder das öffentliche X.509-Zertifikat hier einfügen. Der zugehörige private Schlüssel bleibt ausschließlich in der Anwendung. Änderungen werden erst beim Speichern übernommen. In WordPress „Reject Unencrypted Assertions“ erst nach erfolgreichem Test aktivieren.</p>
                                <?php if($service): ?>
                                <button class="btn btn-outline-secondary align-self-start" name="action" value="saml_encryption_test" formnovalidate><i class="bi bi-shield-fill-check me-1" aria-hidden="true"></i>Verschlüsselung testen</button>
                                <p class="small text-body-secondary mb-0">Prüft nur die gespeicherten Einstellungen mit künstlichen Testdaten. Ungespeicherte Eingaben bleiben erhalten. Es wird keine Anmeldung ausgelöst und nichts an WordPress gesendet.</p>
                                <div data-saml-encryption-result role="status" aria-live="polite"></div>
                                <?php else: ?><p class="small text-body-secondary mb-0">Den Dienst zuerst speichern, danach kannst du die Verschlüsselung testen.</p><?php endif ?>
                                <?php if($spCertificate!==''&&function_exists('openssl_x509_parse')&&($spInfo=@openssl_x509_parse($spCertificate))): ?><p class="small text-body-secondary text-break mb-0">Zertifikat gültig bis <?= e(gmdate('d.m.Y',(int)($spInfo['validTo_time_t']??0))) ?> · SHA-256: <?= e((string)openssl_x509_fingerprint($spCertificate,'sha256')) ?></p><?php endif ?>
                            </div>
                        </details>
                        <input type="hidden" name="role_form_complete" value="1">
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-primary" name="action" value="client_save"><i class="bi bi-<?= $service ? 'floppy-fill' : 'plus-lg' ?> service-icon me-1" aria-hidden="true"></i><?= $service ? 'Speichern' : 'Dienst anlegen' ?></button>
                            <?php if ($service): ?>
                                <?php if(!empty($service['api_enabled'])): ?><button class="btn btn-outline-secondary" name="action" value="client_rotate" formnovalidate data-rotate-service><i class="bi bi-key-fill service-icon me-1" aria-hidden="true"></i>Schlüssel ersetzen</button><?php endif ?>
                                <button class="btn btn-outline-danger" name="action" value="client_delete" formnovalidate data-remove-service><i class="bi bi-trash-fill service-icon me-1" aria-hidden="true"></i>Dienst entfernen</button>
                            <?php endif ?>
                        </div>
                    </form>
                </details>
            <?php endforeach ?>
        </div>
    </div>
</section>
