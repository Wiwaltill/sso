<?php declare(strict_types=1); ?>
<h1 class="h3">System</h1>
<nav class="d-flex flex-wrap gap-2 my-3" aria-label="Systembereiche">
    <a class="btn btn-sm btn-outline-secondary" href="#design"><i class="bi bi-palette-fill service-icon me-1" aria-hidden="true"></i>Corporate Design</a>
    <a class="btn btn-sm btn-outline-secondary" href="#services"><i class="bi bi-grid-3x3-gap-fill service-icon me-1" aria-hidden="true"></i>Dienste</a>
    <a class="btn btn-sm btn-outline-secondary" href="#connected-services"><i class="bi bi-link-45deg service-icon me-1" aria-hidden="true"></i>Dienste koppeln</a>
    <a class="btn btn-sm btn-outline-secondary" href="#email"><i class="bi bi-envelope-fill me-1" aria-hidden="true"></i>E-Mail</a>
<a class="btn btn-sm btn-outline-secondary" href="?page=updates"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Updates</a>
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
            <div class="row g-3">
                <?php foreach (['primary_color' => 'Hauptfarbe (Buttons und Akzente)', 'header_color' => 'Headerfarbe'] as $key => $label): ?>
                    <?php $default = \ProductionPortal\defaultDesign()[$key]; ?>
                    <div class="col-md-6" data-color-field data-color-default="<?= e($default) ?>">
                        <label class="form-label" for="<?= $key ?>"><?= $label ?></label>
                        <div class="d-flex align-items-start gap-2">
                            <details class="brand-picker flex-grow-1">
                                <summary class="form-control" aria-label="<?= $label ?> auswählen">
                                    <span class="brand-color-chip" data-color-chip></span>
                                    <span data-color-label><?= e(strtoupper($design[$key])) ?></span>
                                    <i class="bi bi-chevron-down service-icon ms-auto" aria-hidden="true"></i>
                                </summary>
                                <div class="brand-picker-panel">
                                    <label class="form-label">Hex-Farbcode
                                        <input class="form-control" id="<?= $key ?>" name="<?= $key ?>" value="<?= e(strtoupper($design[$key])) ?>" pattern="#[0-9A-Fa-f]{6}" maxlength="7" required spellcheck="false" autocomplete="off" data-color-hex>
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
                                <i class="bi bi-arrow-counterclockwise service-icon" aria-hidden="true"></i>
                                Zurücksetzen
                            </button>
                        </div>
                        <div class="small mt-2" data-color-contrast aria-live="polite"></div>
                    </div>
                <?php endforeach ?>
            </div>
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
            <button class="btn btn-primary align-self-start" name="action" value="design"><i class="bi bi-floppy-fill service-icon me-1" aria-hidden="true"></i>Design speichern</button>
        </form>
    </div>
</section>

<section id="services" class="card shadow-sm mb-4 settings-anchor">
    <div class="card-body p-4">
        <h2 class="h5">Dienste</h2>
        <?php $orderItems=\ProductionPortal\serviceOrderCatalog($db,$apps,$config); ?>
        <section id="service-order" class="mb-4" aria-labelledby="service-order-title">
            <h3 id="service-order-title" class="h6">Reihenfolge</h3>
            <p class="small text-body-secondary">Dienste am Griff ziehen oder mit den Pfeilen verschieben. Die Reihenfolge gilt für Dashboard und Dienste-Menüs. Kontofreigaben bleiben unverändert.</p>
            <?php if ($orderItems): ?>
            <form method="post" action="?page=system#service-order" data-service-order>
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="service_order">
                <input type="hidden" name="order" value="<?= e(json_encode(array_column($orderItems,'order_key'),JSON_THROW_ON_ERROR)) ?>">
                <ol class="list-group mb-3" data-order-list>
                    <?php foreach($orderItems as $index=>$item): ?>
                    <li class="list-group-item d-flex align-items-center gap-2" data-order-item="<?= e($item['order_key']) ?>">
                        <span draggable="true" data-order-handle class="service-order-handle p-1" title="Zum Sortieren ziehen" aria-hidden="true"><i class="bi bi-grip-vertical"></i></span>
                        <?php serviceIcon($item['icon']); ?><span class="flex-grow-1 text-break" data-order-name><?= e($item['name']) ?></span>
                        <button class="btn btn-sm btn-outline-secondary" type="button" data-order-move="up" aria-label="<?= e($item['name']) ?> nach oben" <?= $index===0?'disabled':'' ?>><i class="bi bi-caret-up-fill" aria-hidden="true"></i></button>
                        <button class="btn btn-sm btn-outline-secondary" type="button" data-order-move="down" aria-label="<?= e($item['name']) ?> nach unten" <?= $index===count($orderItems)-1?'disabled':'' ?>><i class="bi bi-caret-down-fill" aria-hidden="true"></i></button>
                    </li>
                    <?php endforeach ?>
                </ol>
                <p class="visually-hidden" data-order-status aria-live="polite"></p>
                <button class="btn btn-primary" type="submit"><i class="bi bi-floppy-fill me-1" aria-hidden="true"></i>Reihenfolge speichern</button>
            </form>
            <?php else: ?><p class="text-body-secondary small">Noch keine Dienste angelegt.</p><?php endif ?>
        </section>

        <p class="text-body-secondary">Zusätzliche Dienste ohne SSO erscheinen für die hier oder unter Team freigegebenen Konten.</p>
        <?php $listedSsoApps = array_diff_key(array_intersect_key($apps, $config['apps'] ?? []), array_fill_keys($disabledSso, true)); ?>
        <?php if ($listedSsoApps): ?>
        <h3 class="h6">SSO-Anwendungen</h3>
        <div class="vstack gap-2 mb-3">
            <?php foreach ($listedSsoApps as $key => [$name, $description]): ?>
                <?php
                $callback = $config['apps'][$key]['url'] ?? null;
                $service = $ssoServices[$key] ?? ['name' => $name, 'description' => $description, 'url' => ''];
                $service['icon'] = $serviceIcons[$key] ?? '';
                $defaultIcon = 'cloud';
                $editing = $error !== null && ($_POST['action'] ?? '') === 'sso_service' && ($_POST['app'] ?? '') === $key;
                ?>
                <details class="border rounded p-3" <?= $editing ? 'open' : '' ?>>
                    <summary class="fw-semibold text-break"><?= e($service['name']) ?> <span class="fw-normal text-body-secondary small">· Bearbeiten</span></summary>
                    <form method="post" action="?page=system#services" class="vstack gap-3 mt-3">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="app" value="<?= e($key) ?>">
                        <?php require __DIR__ . '/service-fields.php'; ?>
                        <div class="small text-body-secondary text-break">SSO-Rücksprungadresse · <?= e($callback) ?></div>
                        <div class="d-flex gap-2 flex-wrap">
                            <button class="btn btn-primary" name="action" value="sso_service"><i class="bi bi-floppy-fill service-icon me-1" aria-hidden="true"></i>Dienst speichern</button>
                            <button class="btn btn-outline-danger" name="action" value="sso_remove" formnovalidate data-remove-service><i class="bi bi-trash-fill service-icon me-1" aria-hidden="true"></i>Dienst entfernen</button>
                        </div>
                    </form>
                </details>
            <?php endforeach ?>
        </div>
        <?php endif ?>
        <h3 class="h6">Weitere Dienste</h3>
        <div class="vstack gap-2">
            <?php foreach (array_merge($services, [null]) as $service): ?>
                <?php
                $callback = null;
                $defaultIcon = 'globe';
                if ($service) $service['icon'] = $serviceIcons[$service['id']] ?? '';
                $editing = $error && ($_POST['action'] ?? '') === 'service'
                    && ($_POST['id'] ?? '') === ($service ? (string) $service['id'] : '');
                ?>
                <details class="border rounded p-3" <?= $editing ? 'open' : '' ?>>
                    <summary class="fw-semibold text-break"><?= e($service['name'] ?? 'Dienst hinzufügen') ?><?php if ($service): ?> <span class="fw-normal text-body-secondary small">· Bearbeiten</span><?php endif ?></summary>
                    <form method="post" action="?page=system#services" class="vstack gap-3 mt-3">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <?php if ($service): ?><input type="hidden" name="id" value="<?= (int) $service['id'] ?>"><?php endif ?>
                        <?php require __DIR__ . '/service-fields.php'; ?>
                        <?php $selectedServiceUsers=$service?array_map('strval',$linkAccess[$service['id']]??[]):[]; require __DIR__.'/service-initial-access.php'; ?>
                        <div class="d-flex gap-2 flex-wrap">
                            <button class="btn btn-primary" name="action" value="service"><i class="bi bi-floppy-fill service-icon me-1" aria-hidden="true"></i>Dienst speichern</button>
                            <?php if ($service): ?>
                                <button class="btn btn-outline-danger" name="action" value="service_delete" formnovalidate data-remove-service><i class="bi bi-trash-fill service-icon me-1" aria-hidden="true"></i>Dienst entfernen</button>
                            <?php endif ?>
                        </div>
                    </form>
                </details>
            <?php endforeach ?>
        </div>
    </div>
</section>

<?php require __DIR__ . '/connected-services-view.php'; ?>

<script src="system.js?v=<?= (int) filemtime(dirname(__DIR__) . '/public/system.js') ?>" defer></script>

<?php require __DIR__ . '/email-view.php'; ?>
