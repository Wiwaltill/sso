<?php declare(strict_types=1); ?>
<h1 class="h3">System</h1>
<nav class="d-flex flex-wrap gap-2 my-3" aria-label="Systembereiche">
    <a class="btn btn-sm btn-outline-secondary" href="#design">Corporate Design</a>
    <a class="btn btn-sm btn-outline-secondary" href="#services">Dienste</a>
    <a class="btn btn-sm btn-outline-secondary" href="#accounts">Portalkonten</a>
</nav>

<section id="design" class="card shadow-sm mb-4 settings-anchor">
    <div class="card-body p-4">
        <h2 class="h5">Corporate Design</h2>
        <form method="post" action="?page=system#design" enctype="multipart/form-data" id="brand-form" class="vstack gap-3">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <label class="form-label mb-0">Firmenname
                <input class="form-control" name="company_name" maxlength="120" value="<?= e($design['company_name']) ?>">
            </label>
            <label class="form-label mb-0">Firmenlogo
                <input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp" aria-describedby="logo-hint">
                <small class="text-body-secondary" id="logo-hint">PNG, JPG oder WebP · maximal 5 MB · transparentes PNG empfohlen</small>
            </label>
            <?php if ($hasLogo): ?>
                <div>
                    <img class="brand-current-logo" src="brand-logo.php" alt="Firmenlogo">
                    <label class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="remove_logo"> Logo entfernen
                    </label>
                </div>
            <?php endif ?>
            <?php foreach ([
                ['primary_color' => 'Hauptfarbe (Buttons und Akzente)', 'header_color' => 'Headerfarbe'],
                ['background_color' => 'Hintergrundfarbe'],
            ] as $colors): ?>
                <div class="row g-3">
                    <?php foreach ($colors as $key => $label): ?>
                        <?php $default = \ProductionPortal\defaultDesign()[$key]; ?>
                        <div class="col-md-6" data-color-field data-color-default="<?= e($default) ?>">
                            <label class="form-label" for="<?= $key ?>"><?= $label ?></label>
                            <div class="d-flex align-items-start gap-2">
                                <details class="brand-picker flex-grow-1">
                                    <summary class="form-control" aria-label="<?= $label ?> auswählen">
                                        <span class="brand-color-chip" data-color-chip></span>
                                        <span data-color-label><?= e(strtoupper($design[$key]) ?: 'Automatisch') ?></span>
                                        <svg class="service-icon ms-auto" viewBox="0 0 16 16" fill="none" stroke="currentColor" aria-hidden="true"><path d="m3 6 5 5 5-5"/></svg>
                                    </summary>
                                    <div class="brand-picker-panel">
                                        <label class="form-label">Hex-Farbcode
                                            <input class="form-control" id="<?= $key ?>" name="<?= $key ?>" value="<?= e(strtoupper($design[$key])) ?>" pattern="#[0-9A-Fa-f]{6}" maxlength="7" <?= $default ? 'required' : 'placeholder="Automatisch"' ?> spellcheck="false" autocomplete="off" data-color-hex>
                                        </label>
                                        <?php foreach (['h' => ['Farbton', 360], 's' => ['Sättigung', 100], 'l' => ['Helligkeit', 100]] as $channel => [$name, $max]): ?>
                                            <label class="form-label small mb-2"><?= $name ?>
                                                <input type="range" min="0" max="<?= $max ?>" step="1" data-color-channel="<?= $channel ?>">
                                            </label>
                                        <?php endforeach ?>
                                        <div class="brand-swatches mt-3" aria-label="Farbvorschläge">
                                            <?php foreach (['0D6EFD', '203A43', '198754', '6F42C1', 'DC3545', 'FD7E14', 'FFC107', '111111', 'FFFFFF'] as $color): ?>
                                                <button type="button" class="brand-swatch" data-color-swatch="#<?= $color ?>" aria-label="Farbe #<?= $color ?>" title="#<?= $color ?>"></button>
                                            <?php endforeach ?>
                                        </div>
                                    </div>
                                </details>
                                <button class="btn btn-outline-secondary" type="button" aria-label="<?= $label ?> zurücksetzen" data-color-reset>
                                    <svg class="service-icon" viewBox="0 0 16 16" fill="none" stroke="currentColor" aria-hidden="true"><path d="M5 4a5 5 0 1 1-2 5m2-5v4m0-4h4"/></svg>
                                    Zurücksetzen
                                </button>
                            </div>
                            <div class="small mt-2" data-color-contrast aria-live="polite"></div>
                        </div>
                    <?php endforeach ?>
                </div>
            <?php endforeach ?>
            <p class="small text-body-secondary mb-0">Schrift auf Buttons und Header wird automatisch hell oder dunkel gewählt.</p>
            <label class="form-label mb-0">Standarddarstellung
                <select class="form-select" name="theme">
                    <?php foreach (['system' => 'System', 'light' => 'Hell', 'dark' => 'Dunkel'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $design['theme'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="brand-preview border rounded overflow-hidden" id="brand-preview">
                <div class="brand-preview-header d-flex align-items-center gap-2 p-3">
                    <img class="portal-logo" alt="" <?= $hasLogo ? 'src="brand-logo.php"' : 'hidden' ?>>
                    <strong class="text-break"><?= e($title) ?></strong>
                </div>
                <div class="d-flex align-items-center gap-3 p-3">
                    <span class="small">Design-Vorschau</span>
                    <span class="btn btn-primary btn-sm">Beispielbutton</span>
                </div>
            </div>
            <button class="btn btn-primary align-self-start" name="action" value="design">Design speichern</button>
        </form>
    </div>
</section>

<section id="services" class="card shadow-sm mb-4 settings-anchor">
    <div class="card-body p-4">
        <h2 class="h5">Dienste</h2>
        <p class="text-body-secondary">Zusätzliche Dienste erscheinen als Links für alle angemeldeten Benutzer.</p>
        <h3 class="h6">SSO-Anwendungen</h3>
        <ul class="list-group list-group-flush mb-3">
            <?php foreach ($apps as $key => [$name]): ?>
                <li class="list-group-item px-0 d-flex flex-wrap justify-content-between gap-1">
                    <span><?= e($name) ?></span>
                    <span class="small text-body-secondary text-break"><?= e($config['apps'][$key]['url'] ?? 'Keine SSO-Adresse eingetragen') ?></span>
                </li>
            <?php endforeach ?>
        </ul>
        <h3 class="h6">Weitere Dienste</h3>
        <div class="vstack gap-2">
            <?php foreach (array_merge($services, [null]) as $service): ?>
                <details class="border rounded p-3">
                    <summary class="fw-semibold text-break"><?= e($service['name'] ?? 'Dienst hinzufügen') ?></summary>
                    <form method="post" action="?page=system#services" class="vstack gap-3 mt-3">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <?php if ($service): ?><input type="hidden" name="id" value="<?= (int) $service['id'] ?>"><?php endif ?>
                        <label class="form-label mb-0">Name<input class="form-control" name="name" maxlength="80" required value="<?= e($service['name'] ?? '') ?>"></label>
                        <label class="form-label mb-0">Beschreibung<input class="form-control" name="description" maxlength="240" value="<?= e($service['description'] ?? '') ?>"></label>
                        <label class="form-label mb-0">HTTPS-Adresse<input class="form-control" type="url" name="url" maxlength="2048" required placeholder="https://…" value="<?= e($service['url'] ?? '') ?>"></label>
                        <div class="d-flex gap-2 flex-wrap">
                            <button class="btn btn-primary" name="action" value="service">Dienst speichern</button>
                            <?php if ($service): ?>
                                <button class="btn btn-outline-danger" name="action" value="service_delete" formnovalidate data-remove-service>Dienst entfernen</button>
                            <?php endif ?>
                        </div>
                    </form>
                </details>
            <?php endforeach ?>
        </div>
    </div>
</section>

<section id="accounts" class="card shadow-sm settings-anchor">
    <div class="card-body p-4">
        <h2 class="h5">Portalkonten</h2>
        <div class="vstack gap-2">
            <?php foreach (array_merge($accounts, [null]) as $account): ?>
                <?php if (!empty($account['admin'])): ?>
                    <p class="mb-1"><?= e($account['username']) ?> · ID <?= (int) $account['id'] ?> · Administrator</p>
                    <?php continue ?>
                <?php endif ?>
                <details class="border rounded p-3">
                    <summary class="fw-semibold"><?= $account ? e($account['username']) . ' · ID ' . (int) $account['id'] : 'Konto anlegen' ?></summary>
                    <form method="post" action="?page=system#accounts" class="vstack gap-3 mt-3">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <?php if ($account): ?><input type="hidden" name="id" value="<?= (int) $account['id'] ?>"><?php endif ?>
                        <label class="form-label mb-0">Benutzername<input class="form-control" name="username" value="<?= e($account['username'] ?? '') ?>" maxlength="64" required <?= $account ? 'readonly' : '' ?>></label>
                        <label class="form-label mb-0"><?= $account ? 'Neues Passwort (optional)' : 'Passwort' ?><input class="form-control" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" <?= $account ? '' : 'required' ?>></label>
                        <div>
                            <label class="form-check"><input class="form-check-input" type="checkbox" name="active" <?= ($account['active'] ?? !$account) ? 'checked' : '' ?>> Aktiv</label>
                            <?php foreach ($apps as $key => [$name]): ?>
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="<?= e($key) ?>" <?= !empty($account[$key]) ? 'checked' : '' ?>> <?= e($name) ?></label>
                            <?php endforeach ?>
                        </div>
                        <button class="btn btn-primary align-self-start" name="action" value="account">Konto speichern</button>
                    </form>
                </details>
            <?php endforeach ?>
        </div>
    </div>
</section>
<script src="system.js?v=<?= (int) filemtime(dirname(__DIR__) . '/public/system.js') ?>" defer></script>
