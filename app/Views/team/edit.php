<?php /** @var array $m @var array $smtp @var array $boxes @var array $access */
require __DIR__ . '/../settings/_tabs.php';
$picked = $access; ?>
<p><a href="<?= e(url('settings/team')) ?>" class="text-decoration-none"><i class="bi bi-chevron-left"></i> Team</a></p>
<div class="row g-4">
    <div class="col-lg-6">
        <form class="panel" method="post" action="<?= e(url('settings/team/' . $m['id'])) ?>">
            <?= csrf_field() ?>
            <div class="panel-head"><h2><?= e($m['name']) ?></h2><span class="small text-body-secondary"><?= e($m['email']) ?></span></div>
            <div class="panel-body vstack gap-3">
                <div><label class="form-label" for="role">Role</label>
                    <select class="form-select" id="role" name="role"><?php foreach (\App\Services\TeamRules::ROLES as $k => [$label, $desc]): ?><option value="<?= e($k) ?>" <?= $m['team_role'] === $k ? 'selected' : '' ?>><?= e($label) ?>: <?= e($desc) ?></option><?php endforeach; ?></select></div>
                <?php require __DIR__ . '/_access.php'; ?>
                <button class="btn btn-primary" type="submit">Save changes</button>
            </div>
        </form>
    </div>
    <div class="col-lg-6">
        <div class="panel"><div class="panel-body vstack gap-3">
            <div class="small text-body-secondary">Joined <?= e(human_date($m['created_at'], user_tz())) ?>. <?= $m['last_login_at'] ? 'Last seen ' . e(human_date($m['last_login_at'], user_tz())) . '.' : 'Has not signed in yet.' ?></div>
            <form method="post" action="<?= e(url('settings/team/' . $m['id'] . '/toggle')) ?>"><?= csrf_field() ?>
                <button class="btn btn-outline-secondary"><?= $m['status'] === 'active' ? 'Suspend (block sign-in)' : 'Allow sign-in again' ?></button></form>
            <form method="post" action="<?= e(url('settings/team/' . $m['id'] . '/delete')) ?>" data-confirm="Remove <?= e($m['name']) ?> from your account? What they created stays."><?= csrf_field() ?>
                <button class="btn btn-outline-danger">Remove from account</button></form>
        </div></div>
    </div>
</div>
