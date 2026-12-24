<?php /** @var array $rows @var array $summary @var string[] $cronLines */
require __DIR__ . '/_tabs.php';
$badge = ['ok' => ['success', t('OK')], 'warn' => ['warning', t('Check')], 'fail' => ['danger', t('Fix')]];
$groups = [];
foreach ($rows as $r) { $groups[$r['group']][] = $r; }
?>
<div class="alert alert-<?= $summary['fail'] ? 'danger' : ($summary['warn'] ? 'warning' : 'success') ?>">
    <?php if ($summary['fail']): ?><?= $summary['warn']
        ? th(':n thing(s) must be fixed before this is safe and reliable to use, plus :m to look at.', ['n' => '<strong>' . (int) $summary['fail'] . '</strong>', 'm' => '<strong>' . (int) $summary['warn'] . '</strong>'])
        : th(':n thing(s) must be fixed before this is safe and reliable to use.', ['n' => '<strong>' . (int) $summary['fail'] . '</strong>']) ?>
    <?php elseif ($summary['warn']): ?><?= th(':head :n thing(s) worth a look.', ['head' => '<strong>' . e(t('Nearly there:')) . '</strong>', 'n' => (string) (int) $summary['warn']]) ?>
    <?php else: ?><strong><?= e(t('All checks passed.')) ?></strong><?php endif; ?>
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
    <div class="card-header fw-semibold"><?= e(t('Cron lines to add')) ?></div>
    <div class="card-body small">
        <p><?= th('In your hosting panel\'s "Cron jobs" page, add these three (adjust the PHP path if your host uses a different one, e.g. :path):', ['path' => '<code>/usr/local/bin/php</code>']) ?></p>
        <pre class="bg-body-tertiary p-2 rounded mb-0"><code><?= e(implode("\n", $cronLines)) ?></code></pre>
    </div>
</div>
