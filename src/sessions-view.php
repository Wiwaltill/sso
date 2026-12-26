<?php declare(strict_types=1); $ownSessions=ProductionPortal\ownPortalSessions($db,(int)$user['id']); ?>
<section class="card mt-4" aria-labelledby="sessions-title"><div class="card-body">
<div class="d-flex align-items-center justify-content-between gap-2 flex-wrap"><h2 id="sessions-title" class="h5 mb-0">Aktive Portalsitzungen</h2>
<?php if(count($ownSessions)>1): ?><form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="session_revoke"><input type="hidden" name="session_id" value="<?= e($_SESSION['portal_session']) ?>"><button class="btn btn-sm btn-outline-danger" name="others" value="1">Alle anderen Sitzungen abmelden</button></form><?php endif ?></div>
<p class="small text-body-secondary mt-2">Die dauerhafte Anmeldung des jeweiligen Geräts wird ebenfalls beendet. Bereits offene Sitzungen angebundener Dienste können bis zu ihrer eigenen Abmeldung oder ihrem Ablauf bestehen bleiben.</p>
<ul class="list-group list-group-flush">
<?php foreach($ownSessions as $entry): $current=$entry['id']===($_SESSION['portal_session']??''); ?>
<li class="list-group-item px-0 d-flex gap-2 align-items-center flex-wrap">
<i class="bi bi-<?= $entry['device']==='Smartphone'?'phone-fill':($entry['device']==='Tablet'?'tablet-fill':'display-fill') ?> fs-4" aria-hidden="true"></i>
<div class="flex-grow-1"><strong><?= e($entry['device']) ?></strong><?= $current?' <span class="badge text-bg-secondary">Diese Sitzung</span>':'' ?><div class="small text-body-secondary"><?= e($entry['browser'].' · '.$entry['platform']) ?> · Anmeldung <?= e(date('d.m.Y H:i',(int)$entry['created'])) ?></div></div>
<form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="session_revoke"><button class="btn btn-sm btn-outline-secondary" name="session_id" value="<?= e($entry['id']) ?>">Sitzung abmelden</button></form>
</li><?php endforeach ?></ul>
</div></section>
