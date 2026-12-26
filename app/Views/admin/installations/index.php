<?php /** @var array $rows @var array $counts @var string $q @var string $state @var bool $strict */
$strict = $strict ?? false; $tz = user_tz();
$tabs = ['' => t('All'), 'online' => t('Online'), 'quiet' => t('Quiet'), 'lapsed' => t('Locked (silent)'), 'blocked' => t('Blocked'), 'never' => t('Never checked'), 'released' => t('Released')];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Installations')) ?> <span class="text-body-secondary small">(<?= e(t('self-hosted copies')) ?>)</span></h1>
    <form method="get" class="d-flex gap-2"><input type="hidden" name="state" value="<?= e($state) ?>">
        <input class="form-control" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Domain, customer or token…')) ?>" maxlength="80">
        <button class="btn btn-outline-secondary"><?= e(t('Search')) ?></button></form>
</div>
<form method="post" action="<?= e(url('admin/installations/strict')) ?>" class="panel p-3 mb-3 d-flex flex-wrap gap-3 align-items-center justify-content-between">
    <?= csrf_field() ?>
    <div class="small"><strong><?= e($strict ? t('Strict mode: on') : t('Strict mode: off')) ?></strong><br><span class="text-body-secondary"><?= e(t('When on, a copy that reports changed program files is refused its license at the next check. When off, you only see the flag below.')) ?></span></div>
    <input type="hidden" name="on" value="<?= $strict ? '0' : '1' ?>">
    <button class="btn btn-outline-secondary btn-sm"><?= e($strict ? t('Turn off') : t('Turn on')) ?></button>
</form>
<ul class="nav nav-pills mb-3 small">
    <?php foreach ($tabs as $k => $label): ?>
        <li class="nav-item"><a class="nav-link <?= $state === $k ? 'active' : '' ?>" href="<?= e(url('admin/installations') . '?' . http_build_query(array_filter(['state' => $k, 'q' => $q]))) ?>">
            <?= e($label) ?><?= $k !== '' ? ' (' . (int) ($counts[$k] ?? 0) . ')' : '' ?></a></li>
    <?php endforeach; ?>
</ul>
<?php if (!$rows): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5"><?= e(t('No installations here yet. They appear when a customer activates a self-hosted token.')) ?></div></div>
<?php else: ?>
<div class="card"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th><?= e(t('Domain')) ?></th><th><?= e(t('Customer / token')) ?></th><th><?= e(t('Plan')) ?></th><th><?= e(t('Version')) ?></th><th><?= e(t('Last check-in')) ?></th><th><?= e(t('Files')) ?></th><th><?= e(t('Status')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $h = $r['health']; ?>
            <tr>
                <td class="fw-semibold"><?= e($r['domain']) ?><div class="small text-body-secondary"><?= e(t('since')) ?> <?= e(human_date($r['created_at'], $tz, 'd M Y')) ?></div></td>
                <td><?php if (!empty($r['owner_name'])): ?><strong><?= e($r['owner_name']) ?></strong><?= !empty($r['owner_company']) ? ' · ' . e($r['owner_company']) : '' ?><div class="small text-body-secondary"><?= e($r['owner_email'] ?? '') ?></div><?php else: ?><?= e($r['issued_to'] ?: '—') ?><?php endif; ?><div class="small text-body-secondary font-monospace">••••<?= e($r['token_hint']) ?></div></td>
                <td><?= e($r['plan_name'] ?? '—') ?><?php if ($r['expires_at']): ?><div class="small text-body-secondary"><?= e(t('until')) ?> <?= e(human_date($r['expires_at'], $tz, 'd M Y')) ?></div><?php endif; ?></td>
                <td class="small"><?= e($r['app_version'] ?: '—') ?></td>
                <td class="small"><?= $r['last_check_at'] ? e(human_date($r['last_check_at'], $tz)) : e(t('never')) ?><div class="text-body-secondary"><?= e($r['ip_address'] ?: '') ?></div></td>
                <?php $is = (string) ($r['integrity_status'] ?? ''); ?>
                <td><?php if ($is === 'ok'): ?><span class="badge text-bg-success"><?= e(t('Intact')) ?></span><?php elseif ($is === 'modified' || $is === 'bad_signature'): ?><span class="badge text-bg-danger" title="<?= e($r['integrity_detail'] ?? '') ?>"><?= e(t('Modified')) ?></span><div class="small text-body-secondary"><?= e($r['integrity_detail'] ?? '') ?></div><?php elseif ($is === ''): ?><span class="text-body-secondary small">—</span><?php else: ?><span class="badge text-bg-warning" title="<?= e(t('Not reported or cannot be checked')) ?>"><?= e(t('Unverified')) ?></span><?php endif; ?></td>
                <td><span class="badge text-bg-<?= e($h['class']) ?>" title="<?= e($h['detail']) ?>"><?= e($h['label']) ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div></div>
<?php endif; ?>
