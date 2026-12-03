<?php /** @var array $rows @var string $q @var string $reason @var int $total @var int $page @var int $pages */
$tz = user_tz();
$labels = ['unsubscribed' => 'Unsubscribed', 'hard_bounce' => 'Bounced', 'complaint' => 'Complained', 'manual' => 'Blocked by you'];
$cls = ['unsubscribed' => 'secondary', 'hard_bounce' => 'danger', 'complaint' => 'danger', 'manual' => 'dark'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Do-not-email list</h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('reports')) ?>"><i class="bi bi-arrow-left"></i> Reports</a>
</div>
<p class="text-body-secondary">Addresses here are skipped by every campaign, even if they are in your groups. People are added automatically when they unsubscribe or their address bounces.</p>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <form class="row g-2" method="get" action="<?= e(url('suppression')) ?>">
            <div class="col-sm-6"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search address" maxlength="100"></div>
            <div class="col-sm-4"><select class="form-select" name="reason" onchange="this.form.submit()"><option value="">Any reason</option>
                <?php foreach ($labels as $k => $l): ?><option value="<?= e($k) ?>" <?= $reason === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
            <div class="col-auto"><button class="btn btn-outline-secondary">Search</button></div>
        </form>
    </div>
    <div class="col-lg-4">
        <form method="post" action="<?= e(url('suppression')) ?>" class="d-flex gap-2"><?= csrf_field() ?>
            <textarea class="form-control" name="emails" rows="1" placeholder="Block addresses (one per line or comma separated)" required></textarea>
            <button class="btn btn-dark text-nowrap">Block</button></form>
    </div>
</div>

<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Address</th><th>Reason</th><th>Added</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr><td><?= e($r['email']) ?></td>
            <td><span class="badge text-bg-<?= e($cls[$r['reason']] ?? 'secondary') ?>"><?= e($labels[$r['reason']] ?? $r['reason']) ?></span></td>
            <td class="small"><?= e(human_date($r['created_at'], $tz)) ?></td>
            <td class="text-end"><?php if (in_array($r['reason'], ['unsubscribed', 'manual'], true)): ?>
                <form method="post" action="<?= e(url('suppression/' . (int) $r['id'] . '/remove')) ?>" data-confirm="Remove this address? Only do this if the person asked to be added back."><?= csrf_field() ?>
                    <button class="btn btn-sm btn-outline-secondary">Remove</button></form>
                <?php else: ?><span class="small text-body-secondary">protected</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="text-center text-body-secondary py-4">Nothing on the list.</td></tr><?php endif; ?>
    </tbody>
</table></div>
<?php if ($pages > 1): ?><div class="card-footer"><?php $path = 'suppression'; $query = array_filter(['q' => $q, 'reason' => $reason]); require __DIR__ . '/../partials/pagination.php'; ?></div><?php endif; ?>
</div>
<div class="small text-body-secondary mt-2"><?= number_format($total) ?> address(es)</div>
