<?php /** @var array $rows @var array $counts @var string $q @var string $state @var bool $strict */
$strict = $strict ?? false; $tz = user_tz();
$tabs = ['' => 'All', 'online' => 'Online', 'quiet' => 'Quiet', 'lapsed' => 'Locked (silent)', 'blocked' => 'Blocked', 'never' => 'Never checked', 'released' => 'Released'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Installations <span class="text-body-secondary small">(self-hosted copies)</span></h1>
    <form method="get" class="d-flex gap-2"><input type="hidden" name="state" value="<?= e($state) ?>">
        <input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Domain, customer or token…" maxlength="80">
        <button class="btn btn-outline-secondary">Search</button></form>
</div>
<form method="post" action="<?= e(url('admin/installations/strict')) ?>" class="panel p-3 mb-3 d-flex flex-wrap gap-3 align-items-center justify-content-between">
    <?= csrf_field() ?>
    <div class="small"><strong>Strict mode: <?= $strict ? 'on' : 'off' ?></strong><br><span class="text-body-secondary">When on, a copy that reports changed program files is refused its license at the next check. When off, you only see the flag below.</span></div>
    <input type="hidden" name="on" value="<?= $strict ? '0' : '1' ?>">
    <button class="btn btn-outline-secondary btn-sm"><?= $strict ? 'Turn off' : 'Turn on' ?></button>
</form>
<ul class="nav nav-pills mb-3 small">
    <?php foreach ($tabs as $k => $label): ?>
        <li class="nav-item"><a class="nav-link <?= $state === $k ? 'active' : '' ?>" href="<?= e(url('admin/installations') . '?' . http_build_query(array_filter(['state' => $k, 'q' => $q]))) ?>">
            <?= e($label) ?><?= $k !== '' ? ' (' . (int) ($counts[$k] ?? 0) . ')' : '' ?></a></li>
    <?php endforeach; ?>
</ul>
<?php if (!$rows): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5">No installations here yet. They appear when a customer activates a self-hosted token.</div></div>
<?php else: ?>
<div class="card"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>Domain</th><th>Customer / token</th><th>Plan</th><th>Version</th><th>Last check-in</th><th>Files</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $h = $r['health']; ?>
            <tr>
                <td class="fw-semibold"><?= e($r['domain']) ?><div class="small text-body-secondary">since <?= e(human_date($r['created_at'], $tz, 'd M Y')) ?></div></td>
                <td><?php if (!empty($r['owner_name'])): ?><strong><?= e($r['owner_name']) ?></strong><?= !empty($r['owner_company']) ? ' · ' . e($r['owner_company']) : '' ?><div class="small text-body-secondary"><?= e($r['owner_email'] ?? '') ?></div><?php else: ?><?= e($r['issued_to'] ?: '—') ?><?php endif; ?><div class="small text-body-secondary font-monospace">••••<?= e($r['token_hint']) ?></div></td>
                <td><?= e($r['plan_name'] ?? '—') ?><?php if ($r['expires_at']): ?><div class="small text-body-secondary">until <?= e(human_date($r['expires_at'], $tz, 'd M Y')) ?></div><?php endif; ?></td>
                <td class="small"><?= e($r['app_version'] ?: '—') ?></td>
                <td class="small"><?= $r['last_check_at'] ? e(human_date($r['last_check_at'], $tz)) : 'never' ?><div class="text-body-secondary"><?= e($r['ip_address'] ?: '') ?></div></td>
                <?php $is = (string) ($r['integrity_status'] ?? ''); ?>
                <td><?php if ($is === 'ok'): ?><span class="badge text-bg-success">Intact</span><?php elseif ($is === 'modified' || $is === 'bad_signature'): ?><span class="badge text-bg-danger" title="<?= e($r['integrity_detail'] ?? '') ?>">Modified</span><div class="small text-body-secondary"><?= e($r['integrity_detail'] ?? '') ?></div><?php elseif ($is === ''): ?><span class="text-body-secondary small">—</span><?php else: ?><span class="badge text-bg-warning" title="Not reported or cannot be checked">Unverified</span><?php endif; ?></td>
                <td><span class="badge text-bg-<?= e($h['class']) ?>" title="<?= e($h['detail']) ?>"><?= e($h['label']) ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div></div>
<?php endif; ?>
