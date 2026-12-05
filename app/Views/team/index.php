<?php /** @var array $members @var array $invites @var array $seats @var array $smtp @var array $boxes @var ?array $newLink */
require __DIR__ . '/../settings/_tabs.php';
$free = \App\Services\TeamRules::seatsLeft($seats['max'], $seats['members'], $seats['pending']);
$picked = ['smtp' => array_map(static fn($a) => (int) $a['id'], $smtp), 'mailbox' => array_map(static fn($b) => (int) $b['id'], $boxes)];
$tz = user_tz();
?>
<?php if ($newLink): ?>
    <div class="alert alert-success">
        <strong>Invitation ready for <?= e($newLink['name']) ?>.</strong> Send them this link. It works once and expires in <?= (int) \App\Services\TeamRules::INVITE_DAYS ?> days.
        <div class="input-group mt-2"><input class="form-control font-monospace small" id="invlink" readonly value="<?= e($newLink['link']) ?>"><button class="btn btn-outline-secondary" type="button" onclick="var i=document.getElementById('invlink');i.select();navigator.clipboard&&navigator.clipboard.writeText(i.value)">Copy</button></div>
        <?php if (!empty($newLink['note'])): ?><div class="small mt-2"><?= e($newLink['note']) ?></div><?php endif; ?>
        <div class="small mt-2 text-body-secondary">For your security the link is shown only now. If you lose it, cancel the invitation and send a new one.</div>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="panel">
            <div class="panel-head"><h2>People in your account</h2><span class="small text-body-secondary"><?= (int) ($seats['members'] + 1) ?> of <?= (int) $seats['max'] ?> seats used<?= $seats['pending'] ? ' (+' . (int) $seats['pending'] . ' pending)' : '' ?></span></div>
            <ul class="list-plain">
                <li><span class="avatar" aria-hidden="true"><?= e(strtoupper(substr((string) $me['name'], 0, 1))) ?></span><span class="grow"><strong><?= e($me['name']) ?></strong> <span class="badge text-bg-primary">Owner</span><small><?= e($me['email']) ?></small></span></li>
                <?php foreach ($members as $m): ?>
                    <li>
                        <span class="avatar" aria-hidden="true"><?= e(strtoupper(substr((string) $m['name'], 0, 1))) ?></span>
                        <span class="grow"><a href="<?= e(url('settings/team/' . $m['id'])) ?>"><?= e($m['name']) ?></a>
                            <small><?= e($m['email']) ?> · <?= $m['last_login_at'] ? 'last seen ' . e(human_date($m['last_login_at'], $tz)) : 'has not signed in yet' ?></small></span>
                        <span class="badge text-bg-secondary"><?= e(\App\Services\TeamRules::ROLES[$m['team_role']][0] ?? 'Member') ?></span>
                        <?php if ($m['status'] !== 'active'): ?><span class="badge text-bg-warning">Suspended</span><?php endif; ?>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('settings/team/' . $m['id'])) ?>">Manage</a>
                    </li>
                <?php endforeach; ?>
                <?php foreach ($invites as $i): ?>
                    <li>
                        <span class="avatar" style="background:var(--mf-signal);color:#2A1D05" aria-hidden="true"><i class="bi bi-envelope"></i></span>
                        <span class="grow"><strong><?= e($i['name']) ?></strong><small><?= e($i['email']) ?> · invitation expires <?= e(human_date($i['expires_at'], $tz)) ?></small></span>
                        <span class="badge text-bg-warning">Invited</span>
                        <form method="post" action="<?= e(url('settings/team/invites/' . $i['id'] . '/revoke')) ?>" data-confirm="Cancel this invitation?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary">Cancel</button></form>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <div class="card mt-3"><div class="card-body small">
            <strong>What each role can do</strong>
            <?php foreach (\App\Services\TeamRules::ROLES as [$label, $desc]): ?><div class="mt-1"><span class="fw-medium"><?= e($label) ?>:</span> <?= e($desc) ?></div><?php endforeach; ?>
        </div></div>
    </div>

    <div class="col-lg-5">
        <section class="panel">
            <div class="panel-head"><h2>Add a team member</h2></div>
            <div class="panel-body">
                <?php if ($free < 1): ?>
                    <div class="alert alert-warning mb-0">
                        <?= $seats['max'] <= 1 ? 'Your plan has one seat (just you).' : 'All ' . (int) $seats['max'] . ' seats are in use.' ?>
                        Renew or upgrade to a plan with more team seats to add people. <a class="alert-link" href="<?= e(url('license')) ?>">License</a>
                    </div>
                <?php else: ?>
                <form method="post" action="<?= e(url('settings/team/invite')) ?>" class="vstack gap-3">
                    <?= csrf_field() ?>
                    <div><label class="form-label" for="tn">Name</label><input class="form-control" id="tn" name="name" value="<?= e(old('name')) ?>" required maxlength="120"></div>
                    <div><label class="form-label" for="te">Email</label><input class="form-control" id="te" type="email" name="email" value="<?= e(old('email')) ?>" required maxlength="190"></div>
                    <div><label class="form-label" for="tr">Role</label>
                        <select class="form-select" id="tr" name="role"><?php foreach (\App\Services\TeamRules::ROLES as $k => [$label]): ?><option value="<?= e($k) ?>" <?= old('role', 'editor') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
                    <?php require __DIR__ . '/_access.php'; ?>
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="send_email" value="1" id="se" checked><label class="form-check-label" for="se">Also email the link (sent from your own sending account)</label></div>
                    <button class="btn btn-primary" type="submit">Create invitation</button>
                </form>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
