<?php /** @var array $campaigns @var string $status @var int $total @var int $page @var int $pages @var array $counts */
$tz = user_tz();
$counts = $counts ?? [];
$all = array_sum($counts);
$tabs = ['' => t('All'), 'draft' => t('Drafts'), 'scheduled' => t('Scheduled'), 'sending' => t('Sending'), 'paused' => t('Paused'), 'completed' => t('Completed'), 'cancelled' => t('Cancelled'), 'failed' => t('Failed')];
$repeatLabels = ['daily' => t('Every day'), 'weekly' => t('Every week'), 'monthly' => t('Every month')];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Campaigns')) ?></h1>
    <a class="btn btn-primary" href="<?= e(url('campaigns/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('New campaign')) ?></a>
</div>

<nav class="cp-chips" aria-label="<?= e(t('Status')) ?>">
    <?php foreach ($tabs as $k => $label):
        $n = $k === '' ? $all : ($counts[$k] ?? 0);
        if ($k !== '' && $n === 0 && $status !== $k) { continue; } ?>
        <a class="cp-chip <?= $status === $k ? 'active' : '' ?>" href="<?= e(url('campaigns' . ($k !== '' ? '?status=' . $k : ''))) ?>"<?= $status === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if ($counts): ?> <span class="n"><?= number_format($n) ?></span><?php endif; ?></a>
    <?php endforeach; ?>
</nav>

<?php if (!$campaigns): ?>
    <div class="cp-empty">
        <i class="bi bi-send"></i>
        <p class="mt-2 mb-3 text-body-secondary"><?= e($status !== '' ? t('No campaigns with this status.') : t('No campaigns yet. Send your first one to a group of contacts.')) ?></p>
        <?php if ($status === ''): ?><a class="btn btn-primary" href="<?= e(url('campaigns/create')) ?>"><?= e(t('Create a campaign')) ?></a><?php endif; ?>
    </div>
<?php else: ?>
<div class="cp-list">
    <?php foreach ($campaigns as $c):
        $total = (int) $c['total_recipients'];
        $fin = (int) $c['finished'];
        $pct = $total > 0 ? (int) floor($fin / $total * 100) : 0;
        $openPct = $fin > 0 ? number_format((int) $c['opened'] / $fin * 100, 0) . '%' : ''; ?>
    <div class="cp-card cp-<?= e($c['status']) ?>">
        <div class="min-w-0">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a class="cp-title stretched-link" href="<?= e(url('campaigns/' . (int) $c['id'])) ?>"><?= e($c['name']) ?></a>
                <?= status_badge($c['status']) ?>
            </div>
            <div class="cp-subject"><?= e($c['subject']) ?></div>
            <div class="cp-meta">
                <span><i class="bi bi-clock"></i> <?= e(human_date($c['completed_at'] ?: ($c['started_at'] ?: $c['scheduled_at']), $tz)) ?></span>
                <?php if ($c['repeat_rule'] !== 'none'): ?><span><i class="bi bi-arrow-repeat"></i> <?= e($repeatLabels[$c['repeat_rule']] ?? $c['repeat_rule']) ?></span><?php endif; ?>
            </div>
            <?php if ($c['last_error']): ?><div class="small text-danger mt-1"><i class="bi bi-exclamation-triangle"></i> <?= e(t((string) $c['last_error'])) ?></div><?php endif; ?>
        </div>
        <?php if ($total > 0): ?>
        <div class="cp-side" style="min-width:15rem">
            <div><div class="cp-fig"><?= number_format($fin) ?> / <?= number_format($total) ?></div><div class="cp-lab"><?= e(t('Progress')) ?></div></div>
            <div><div class="cp-fig"><?= number_format((int) $c['opened']) ?> <?php if ($openPct !== ''): ?><small><?= e($openPct) ?></small><?php endif; ?></div><div class="cp-lab"><?= e(t('Opened')) ?></div></div>
            <div class="cp-bar" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= $pct ?>%"></span></div>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php if ($pages > 1): ?><div class="mt-3"><?php $path = 'campaigns'; $query = $status !== '' ? ['status' => $status] : []; require __DIR__ . '/../partials/pagination.php'; ?></div><?php endif; ?>
<?php endif; ?>
