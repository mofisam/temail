<?php /** @var array $ids @var ?array $cmp @var array $choices @var bool $tooFew */
$tz = user_tz();
$pct = static fn(float $v): string => number_format($v * 100, 1) . '%';
$mark = static fn(?int $best, int $id): string => $best === $id ? ' <span class="badge text-bg-success">' . e(t('Best')) . '</span>' : '';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Compare campaigns')) ?></h1>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('reports')) ?>"><?= e(t('Back to reports')) ?></a>
</div>

<form method="get" action="<?= e(url('reports/compare')) ?>" class="card mb-4">
    <div class="card-header fw-semibold"><?= e(t('Pick 2 to :n campaigns', ['n' => \App\Services\CampaignAnalytics::MAX_COMPARE])) ?></div>
    <?php if (!$choices): ?>
        <div class="card-body text-body-secondary"><?= e(t('No campaigns have been sent yet.')) ?></div>
    <?php else: ?>
    <ul class="list-group list-group-flush">
        <?php foreach ($choices as $c): ?>
            <li class="list-group-item"><div class="form-check">
                <input class="form-check-input" type="checkbox" name="ids[]" value="<?= (int) $c['id'] ?>" id="c<?= (int) $c['id'] ?>" <?= in_array((int) $c['id'], $ids, true) ? 'checked' : '' ?>>
                <label class="form-check-label" for="c<?= (int) $c['id'] ?>"><?= e($c['name']) ?> <span class="small text-body-secondary"><?= e(human_date($c['started_at'], $tz)) ?></span></label>
            </div></li>
        <?php endforeach; ?>
    </ul>
    <div class="card-footer"><button class="btn btn-primary btn-sm"><?= e(t('Compare')) ?></button></div>
    <?php endif; ?>
</form>

<?php if ($tooFew): ?><div class="alert alert-warning"><?= e(t('Pick at least two campaigns to compare.')) ?></div><?php endif; ?>

<?php if ($cmp !== null): $b = $cmp['best']; ?>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th><?= e(t('Campaign')) ?></th><th class="text-end"><?= e(t('Sent')) ?></th><th class="text-end"><?= e(t('Opened')) ?></th><th class="text-end"><?= e(t('Clicked')) ?></th><th class="text-end"><?= e(t('Bounced')) ?></th><th class="text-end"><?= e(t('Unsubscribed')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($cmp['rows'] as $r): $id = (int) $r['id']; ?>
        <tr>
            <td><a class="text-decoration-none" href="<?= e(url('campaigns/' . $id)) ?>"><?= e($r['name']) ?></a><div class="small text-body-secondary"><?= e($r['subject']) ?></div></td>
            <td class="text-end"><?= number_format((int) $r['sent']) ?></td>
            <td class="text-end"><?= number_format((int) $r['opened']) ?> <span class="text-body-secondary small"><?= e($pct($r['open_rate'])) ?></span><?= $mark($b['open_rate'], $id) ?></td>
            <td class="text-end"><?= number_format((int) $r['clicked']) ?> <span class="text-body-secondary small"><?= e($pct($r['click_rate'])) ?></span><?= $mark($b['click_rate'], $id) ?></td>
            <td class="text-end"><?= number_format((int) $r['bounced']) ?> <span class="text-body-secondary small"><?= e($pct($r['bounce_rate'])) ?></span><?= $mark($b['bounce_rate'], $id) ?></td>
            <td class="text-end"><?= number_format((int) $r['unsub']) ?> <span class="text-body-secondary small"><?= e($pct($r['unsub_rate'])) ?></span><?= $mark($b['unsub_rate'], $id) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<div class="card-footer small text-body-secondary"><?= e(t('"Best" is the highest open and click rate and the lowest bounce and unsubscribe rate. Small campaigns can differ by chance, so compare campaigns of similar size.')) ?></div></div>
<?php endif; ?>
