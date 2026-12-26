<?php /** @var array $campaigns @var string $status @var int $total @var int $page @var int $pages */
$tz = user_tz();
$tabs = ['' => t('All'), 'draft' => t('Drafts'), 'scheduled' => t('Scheduled'), 'sending' => t('Sending'), 'paused' => t('Paused'), 'completed' => t('Completed'), 'cancelled' => t('Cancelled'), 'failed' => t('Failed')];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Campaigns')) ?></h1>
    <a class="btn btn-primary" href="<?= e(url('campaigns/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('New campaign')) ?></a>
</div>

<ul class="nav nav-pills mb-3 flex-wrap gap-1">
    <?php foreach ($tabs as $k => $label): ?>
        <li class="nav-item"><a class="nav-link py-1 <?= $status === $k ? 'active' : '' ?>" href="<?= e(url('campaigns' . ($k !== '' ? '?status=' . $k : ''))) ?>"><?= e($label) ?></a></li>
    <?php endforeach; ?>
</ul>

<?php if (!$campaigns): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5">
        <i class="bi bi-send fs-1"></i>
        <p class="mt-2 mb-3"><?= e($status !== '' ? t('No campaigns with this status.') : t('No campaigns yet. Send your first one to a group of contacts.')) ?></p>
        <?php if ($status === ''): ?><a class="btn btn-primary" href="<?= e(url('campaigns/create')) ?>"><?= e(t('Create a campaign')) ?></a><?php endif; ?>
    </div></div>
<?php else: ?>
<div class="card"><div class="table-responsive">
<table class="table table-hover align-middle mb-0">
    <thead><tr><th><?= e(t('Campaign')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('When')) ?></th><th class="text-end"><?= e(t('Progress')) ?></th><th class="text-end"><?= e(t('Opened')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($campaigns as $c):
        $total = (int) $c['total_recipients'];
        $pct = $total > 0 ? (int) floor(((int) $c['finished'] / $total) * 100) : 0; ?>
        <tr>
            <td>
                <a class="fw-semibold text-decoration-none" href="<?= e(url('campaigns/' . (int) $c['id'])) ?>"><?= e($c['name']) ?></a>
                <?php if ($c['repeat_rule'] !== 'none'): ?><span class="badge text-bg-light border"><i class="bi bi-arrow-repeat"></i> <?= e(['daily' => t('Every day'), 'weekly' => t('Every week'), 'monthly' => t('Every month')][$c['repeat_rule']] ?? $c['repeat_rule']) ?></span><?php endif; ?>
                <div class="small text-body-secondary text-truncate" style="max-width:26rem"><?= e($c['subject']) ?></div>
                <?php if ($c['last_error']): ?><div class="small text-danger"><?= e(t((string) $c['last_error'])) ?></div><?php endif; ?>
            </td>
            <td><?= status_badge($c['status']) ?></td>
            <td class="small"><?= e(human_date($c['completed_at'] ?: ($c['started_at'] ?: $c['scheduled_at']), $tz)) ?></td>
            <td class="text-end" style="min-width:9rem">
                <?php if ($total > 0): ?>
                    <div class="small"><?= number_format((int) $c['finished']) ?> / <?= number_format($total) ?></div>
                    <div class="progress" style="height:4px"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
                <?php else: ?><span class="text-body-secondary">—</span><?php endif; ?>
            </td>
            <td class="text-end"><?= $total > 0 ? number_format((int) $c['opened']) : '—' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php if ($pages > 1): ?><div class="card-footer"><?php $path = 'campaigns'; $query = $status !== '' ? ['status' => $status] : []; require __DIR__ . '/../partials/pagination.php'; ?></div><?php endif; ?>
</div>
<?php endif; ?>
