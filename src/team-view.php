<?php declare(strict_types=1); ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Team</h1>
    <button class="btn btn-primary" type="button" data-open-dialog="team-dialog"><i class="bi bi-plus-lg service-icon me-1" aria-hidden="true"></i>Konto</button>
</div>
<section class="card card-body suite-team"><h2 class="h5">Konten</h2><div class="vstack gap-0">
    <?php foreach ($accounts as $account): ?>
        <article class="suite-account-row border-top">
            <div class="py-2 d-flex justify-content-between align-items-center gap-3 flex-wrap">
                <div class="d-flex align-items-center gap-3">
                    <?php profileAvatar($account); ?>
                    <div class="text-break">
                        <strong><?= e(profileName($account)) ?></strong>
                        <?php if (!$account['active']): ?><span class="badge text-bg-secondary">Inaktiv</span><?php endif ?>
                        <div class="text-body-secondary small">
                            <?= e($account['username']) ?><?= $account['email'] !== '' ? ' · ' . e($account['email']) : ' · E-Mail fehlt' ?> · ID <?= (int) $account['id'] ?> · <?= $account['admin'] ? 'Administrator' : 'Teammitglied' ?>
                        </div>
                    </div>
                </div>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <?php $payload = array_intersect_key($account, array_flip(['id', 'username', 'first_name', 'last_name', 'email', 'active', 'admin', 'production-cloud'])); ?>
                    <?php $payload['tools'] = array_values(array_filter(array_column($managedClients, 'id'), static fn(string $id): bool => in_array((string) $account['id'], array_map('strval', $clientAccess[$id] ?? []), true))); ?>
                    <?php $payload['service_roles']=[];foreach($serviceRoles['assignments'] as $roleClient=>$roleUsers)$payload['service_roles'][$roleClient]=$roleUsers[$account['id']]??[]; ?>
                    <?php $payload['self']=(int)$account['id']===(int)$user['id']; ?>
                    <?php $payload['links']=array_values(array_map('strval',array_column(array_filter($services,static fn(array $link):bool=>in_array((string)$account['id'],array_map('strval',$linkAccess[$link['id']]??[]),true)),'id'))); ?>
                    <button class="btn btn-sm btn-outline-primary" type="button" data-open-dialog="team-dialog"
                            data-account="<?= e(json_encode($payload, JSON_THROW_ON_ERROR)) ?>"><i class="bi bi-pencil-fill service-icon me-1" aria-hidden="true"></i>Bearbeiten</button>
                <?php if ((int) $account['id'] !== (int) $user['id']): ?>
                    <?php if ($account['active'] && $account['email'] !== ''): ?>
                        <form method="post" action="?page=team">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
                            <button class="btn btn-sm btn-outline-secondary" name="action" value="invite_resend"><i class="bi bi-envelope-fill me-1" aria-hidden="true"></i>Passwort zurücksetzen</button>
                        </form>
                    <?php endif ?>
                    <form method="post" action="?page=team" data-delete-account="<?= e(profileName($account)) ?>">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
                        <input type="hidden" name="confirm_delete" value="0">
                        <button class="btn btn-sm btn-outline-danger" name="action" value="account_delete"><i class="bi bi-trash-fill me-1" aria-hidden="true"></i>Löschen</button>
                    </form>
                <?php elseif ((int) $account['id'] === (int) $user['id']): ?>
                    <a class="btn btn-sm btn-outline-primary" href="?page=profile">Mein Profil</a>
                <?php endif ?>
                </div>
            </div>
        </article>
    <?php endforeach ?>
</div></section>
<?php if ($accessServices): ?>
<section id="service-access" class="card shadow-sm mt-4 settings-anchor">
    <div class="card-body">
        <h2 class="h5">Freigegebene Konten</h2>
        <p class="small text-body-secondary">Bei Links ohne SSO steuert die Freigabe die Anzeige im Portal. Eine Anmeldung oder Zugriffsbeschränkung auf der Zielseite wird dort verwaltet.</p>
        <div class="vstack gap-2">
            <?php foreach ($accessServices as $client): ?>
                <?php
                $clientId = $client['access_key'];
                $editingAccess = $error !== null && ($_POST['action'] ?? '') === $client['access_action']
                    && ($_POST[$client['access_field']] ?? null) === (string)$client['id'];
                $openAccess = $editingAccess || ($_GET['access'] ?? '') === $clientId;
                $chosenUsers = array_map('strval', $client['users']);
                ?>
                <details class="border rounded p-3" <?= $openAccess ? 'open' : '' ?>>
                    <summary class="fw-semibold"><?= e($client['name']) ?> <span class="small fw-normal text-body-secondary"><?= $client['access_action']==='link_access'?'· Link ohne SSO':'· SSO' ?></span></summary>
                    <form method="post" action="?page=team#service-access" class="vstack gap-2 mt-3">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="action" value="<?= e($client['access_action']) ?>">
                        <input type="hidden" name="<?= e($client['access_field']) ?>" value="<?= e((string)$client['id']) ?>">
                        <?php if($client['access_action']==='client_access'): ?><input type="hidden" name="role_assignments_present" value="1"><?php endif ?>
                        <fieldset>
                            <legend class="visually-hidden">Konten für <?= e($client['name']) ?> freigeben</legend>
                            <?php foreach ($accounts as $account): ?>
                                <?php if (!$account['active']) continue; ?>
                                <div class="portal-access-row" data-role-access>
                                <label class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" data-service-grant name="users[]" value="<?= (int) $account['id'] ?>"
                                        <?= in_array((string) $account['id'], $chosenUsers, true) ? 'checked' : '' ?>>
                                    <?= e(profileName($account)) ?> · <?= e($account['username']) ?>
                                </label>
                                <?php if($client['access_action']==='client_access'){
                                    $roleGranted=in_array((string)$account['id'],$chosenUsers,true);
                                    $roleCatalog=$serviceRoles['catalog'][$clientId]??[];$roleEnabled=$serviceRoles['enabled'][$clientId]??false;
                                    $rolePrefix='service_roles['.$account['id'].']';
                                    $roleSelected=$editingAccess&&isset($_POST['role_assignments_present'])?($_POST['service_roles'][$account['id']]??[]):($serviceRoles['assignments'][$clientId][$account['id']]??[]);
                                    $roleSelected=is_array($roleSelected)?$roleSelected:[];
                                    require __DIR__.'/service-role-fields.php';
                                } ?>
                                </div>
                            <?php endforeach ?>
                        </fieldset>
                        <?php if($client['access_action']==='client_access'): ?><input type="hidden" name="role_form_complete" value="1"><?php endif ?>
                        <button class="btn btn-primary align-self-start" type="submit"><i class="bi bi-floppy-fill service-icon me-1" aria-hidden="true"></i>Freigaben speichern</button>
                    </form>
                </details>
            <?php endforeach ?>
        </div>
    </div>
</section>
<?php endif ?>
<dialog class="account-dialog team-modal shadow" id="team-dialog" aria-labelledby="team-dialog-title">
    <div class="d-flex justify-content-between align-items-center border-bottom p-3">
        <h2 class="h5 mb-0" id="team-dialog-title">Konto anlegen</h2>
        <button class="btn-close" type="button" aria-label="Schließen" data-close-dialog></button>
    </div>
    <form method="post" action="?page=team" class="vstack gap-3 p-3">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="account">
        <input type="hidden" name="id" disabled>
        <div data-account-identity-fields>
            <div class="vstack gap-3">
                <label class="form-label mb-0">Vorname<input class="form-control" name="first_name" maxlength="120"></label>
                <label class="form-label mb-0">Nachname<input class="form-control" name="last_name" maxlength="120"></label>
                <label class="form-label mb-0">Benutzername<input class="form-control" name="username" maxlength="64" required></label>
                <label class="form-label mb-0">E-Mail<input class="form-control" type="email" name="email" maxlength="254" autocomplete="email" required></label>
                <p class="small text-body-secondary mb-0">Neue aktive Konten erhalten per E-Mail einen Link und vergeben ihr Passwort selbst. Für bestehende Konten kann ein Link zum Passwortzurücksetzen gesendet werden.</p>
            </div>
        </div>
        <label class="form-check">
            <input class="form-check-input" type="checkbox" name="active" checked> Aktiv
        </label>
        <input type="hidden" name="role_present" value="1">
        <label class="form-check"><input class="form-check-input" type="checkbox" name="admin"> Administrator</label>
        <small class="text-body-secondary" data-self-account-note hidden>Dein eigenes Konto bleibt aktiv und Administrator. Persönliche Angaben bearbeitest du unter „Mein Profil“.</small>
        <small class="text-body-secondary">Administratoren verwalten Konten, Dienstfreigaben und Systemeinstellungen. Tool-Freigaben werden separat ausgewählt.</small>
        <input type="hidden" name="tools_present" value="1">
        <input type="hidden" name="tool_roles_present" value="1">
        <input type="hidden" name="link_tools_present" value="1">
        <fieldset>
            <legend class="h6">Tools freigeben</legend>
            <?php foreach ($managedClients as $client): ?>
                <div class="portal-access-row" data-role-access>
                <label class="form-check mb-0"><input class="form-check-input" type="checkbox" data-service-grant name="tools[]" value="<?= e($client['id']) ?>"> <?= e($client['name']) ?></label>
                <?php
                $roleGranted=false;
                $roleCatalog=$serviceRoles['catalog'][$client['id']]??[];$roleEnabled=$serviceRoles['enabled'][$client['id']]??false;
                $rolePrefix='tool_roles['.$client['id'].']';$roleSelected=[];$roleTool=$client['id'];
                require __DIR__.'/service-role-fields.php';unset($roleTool);
                ?>
                </div>
            <?php endforeach ?>
            <?php foreach($services as $link): ?><label class="form-check"><input class="form-check-input" type="checkbox" name="links[]" value="<?= (int)$link['id'] ?>"> <?= e($link['name']) ?> <span class="small text-body-secondary">· Link ohne SSO</span></label><?php endforeach ?>
            <?php if (!$managedClients && !$apps && !$services): ?><p class="small text-body-secondary">Noch keine Tools gekoppelt.</p><?php endif ?>
            <?php foreach (array_diff_key($apps, array_fill_keys($disabledSso, true)) as $key => [$name]): ?>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="<?= e($key) ?>"> <?= e($ssoServices[$key]['name'] ?? $name) ?></label>
            <?php endforeach ?>
        </fieldset>
        <input type="hidden" name="role_form_complete" value="1">
        <button class="btn btn-primary align-self-start" data-account-save><i class="bi bi-person-plus-fill service-icon me-1" aria-hidden="true"></i><span data-account-save-label>Konto anlegen</span></button>
    </form>
</dialog>
