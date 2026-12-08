<?php /** @var array $rows @var array $summary @var array $errors */
$badge = ['ok' => ['success', 'OK'], 'warn' => ['warning', 'Check'], 'fail' => ['danger', 'Fix']];
$groups = [];
foreach ($rows as $r) { $groups[$r['group']][] = $r; }
?>
<h1 class="h4 mb-3">Platform status</h1>
<div class="alert alert-<?= $summary['fail'] ? 'danger' : ($summary['warn'] ? 'warning' : 'success') ?>">
    <?php if ($summary['fail']): ?><strong><?= (int) $summary['fail'] ?> thing(s) need fixing now</strong><?= $summary['warn'] ? ', plus ' . (int) $summary['warn'] . ' to look at' : '' ?>.
    <?php elseif ($summary['warn']): ?><strong><?= (int) $summary['warn'] ?> thing(s) worth a look.</strong>
    <?php else: ?><strong>Everything looks healthy.</strong><?php endif; ?>
</div>
<?php foreach ($groups as $group => $items): ?>
    <div class="card mb-3">
        <div class="card-header fw-semibold"><?= e($group) ?></div>
        <ul class="list-group list-group-flush">
            <?php foreach ($items as $r): [$cls, $txt] = $badge[$r['status']]; ?>
                <li class="list-group-item d-flex gap-3 align-items-start">
                    <span class="badge text-bg-<?= $cls ?> mt-1" style="min-width:3.5rem"><?= $txt ?></span>
                    <div><div class="fw-semibold"><?= e($r['label']) ?></div><div class="small text-body-secondary"><?= e($r['detail']) ?></div></div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endforeach; ?>
<div class="card mb-3">
    <div class="card-header fw-semibold">Recent job runs with errors</div>
    <?php if (!$errors): ?>
        <div class="card-body small text-body-secondary">None recorded.</div>
    <?php else: ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Job</th><th>Started</th><th>Errors</th><th>Note</th></tr></thead>
            <tbody><?php foreach ($errors as $x): ?>
                <tr><td><code><?= e($x['job']) ?></code></td><td><?= e(human_date($x['started_at'], user_tz())) ?></td><td><?= (int) $x['errors'] ?></td><td class="small"><?= e((string) $x['note']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</div>
