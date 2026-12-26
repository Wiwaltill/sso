<?php declare(strict_types=1); ?>
<section class="card mb-4" aria-label="Dein Konto"><div class="card-body d-flex align-items-center gap-3 flex-wrap">
<?php profileAvatar($user,true); ?>
<div class="flex-grow-1 text-break"><h1 class="h5 mb-1">Hallo <?= e(profileName($user)) ?>!</h1>
<p class="small text-body-secondary mb-0"><?= e($user['username']) ?><?= !empty($user['email'])?' · '.e($user['email']):'' ?> · <?= !empty($user['admin'])?'Administrator':'Teammitglied' ?></p></div>
<a class="btn btn-sm btn-outline-primary" href="index.php?page=profile"><i class="bi bi-person-fill-gear me-1" aria-hidden="true"></i>Kontoeinstellungen</a>
</div></section>
