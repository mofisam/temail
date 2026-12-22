<?php
/** @var array $contacts @var array $groupsOf @var array $groups @var array $filters @var int $total @var int $page @var int $pages @var int $allCount @var ?int $limit */
$query = array_filter(['q' => $filters['q'], 'status' => $filters['status'], 'group' => $filters['group'], 'sort' => $filters['sort'] !== 'newest' ? $filters['sort'] : ''], static fn($v) => $v !== '');
$returnQs = $query || $page > 1 ? '?' . http_build_query($query + ($page > 1 ? ['page' => $page] : [])) : '';
$statusClass = ['subscribed' => 'success', 'pending' => 'warning', 'unsubscribed' => 'secondary', 'bounced' => 'danger', 'complained' => 'danger', 'blocked' => 'dark'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Contacts')) ?>
        <span class="badge text-bg-light border fs-6 align-middle"><?= number_format($allCount) ?><?= $limit !== null ? ' / ' . number_format($limit) : '' ?></span>
    </h1>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= e(url('contacts/export') . ($query ? '?' . http_build_query($query) : '')) ?>"><i class="bi bi-download"></i> <?= e(t('Export')) ?></a>
        <a class="btn btn-outline-secondary" href="<?= e(url('contacts/import')) ?>"><i class="bi bi-upload"></i> <?= e(t('Import CSV')) ?></a>
        <a class="btn btn-primary" href="<?= e(url('contacts/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('Add contact')) ?></a>
    </div>
</div>

<form class="row g-2 mb-3" method="get" action="<?= e(url('contacts')) ?>">
    <div class="col-12 col-md-4">
        <input class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('Search name, email or company')) ?>">
    </div>
    <div class="col-6 col-md-2">
        <select class="form-select" name="status" onchange="this.form.submit()">
            <option value=""><?= e(t('Any status')) ?></option>
            <?php foreach (array_keys($statusClass) as $s): ?>
                <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(t(ucfirst($s))) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-6 col-md-3">
        <select class="form-select" name="group" onchange="this.form.submit()">
            <option value=""><?= e(t('Any group')) ?></option>
            <option value="none" <?= $filters['group'] === 'none' ? 'selected' : '' ?>><?= e(t('No group')) ?></option>
            <?php foreach ($groups as $g): ?>
                <option value="<?= (int) $g['id'] ?>" <?= $filters['group'] === (string) $g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?> (<?= (int) $g['total'] ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-6 col-md-2">
        <select class="form-select" name="sort" onchange="this.form.submit()">
            <?php foreach (['newest' => t('Newest'), 'oldest' => t('Oldest'), 'email' => t('Email A–Z'), 'name' => t('Name A–Z')] as $k => $l): ?>
                <option value="<?= e($k) ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-6 col-md-1 d-grid"><button class="btn btn-outline-secondary"><i class="bi bi-search"></i></button></div>
</form>

<form method="post" action="<?= e(url('contacts/bulk')) ?>" id="bulk-form">
    <?= csrf_field() ?>
    <input type="hidden" name="return" value="<?= e($returnQs) ?>">
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2" id="bulk-bar">
            <span class="small text-body-secondary me-auto"><?= th(':count selected · :total matching', ['count' => '<span id="sel-count">0</span>', 'total' => number_format($total)]) ?></span>
            <select class="form-select form-select-sm w-auto" name="group_id" aria-label="<?= e(t('Group')) ?>">
                <option value=""><?= e(t('Group…')) ?></option>
                <?php foreach ($groups as $g): ?><option value="<?= (int) $g['id'] ?>"><?= e($g['name']) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-outline-primary" name="action" value="add_group" disabled data-needs-selection><?= e(t('Add to group')) ?></button>
            <button class="btn btn-sm btn-outline-secondary" name="action" value="remove_group" disabled data-needs-selection><?= e(t('Remove from group')) ?></button>
            <button class="btn btn-sm btn-outline-secondary" name="action" value="unsubscribe" disabled data-needs-selection><?= e(t('Unsubscribe')) ?></button>
            <button class="btn btn-sm btn-outline-secondary" name="action" value="resubscribe" disabled data-needs-selection><?= e(t('Resubscribe')) ?></button>
            <button class="btn btn-sm btn-outline-danger" name="action" value="delete" disabled data-needs-selection data-confirm-click="<?= e(t('Delete the selected contacts?')) ?>"><?= e(t('Delete')) ?></button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:2rem"><input class="form-check-input" type="checkbox" id="check-all" aria-label="<?= e(t('Select all on this page')) ?>"></th>
                        <th><?= e(t('Contact')) ?></th><th><?= e(t('Groups')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Added')) ?></th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$contacts): ?>
                    <tr><td colspan="6" class="text-center text-body-secondary py-5">
                        <?= e($total === 0 && $allCount === 0 ? t('No contacts yet. Add one or import a CSV file.') : t('No contacts match these filters.')) ?>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($contacts as $c): ?>
                    <tr>
                        <td><input class="form-check-input row-check" type="checkbox" name="ids[]" value="<?= (int) $c['id'] ?>" aria-label="<?= e(t('Select :email', ['email' => $c['email']])) ?>"></td>
                        <td>
                            <div class="fw-semibold"><?= e(trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))) ?: '<span class="text-body-secondary">—</span>' ?></div>
                            <div class="small text-body-secondary"><?= e($c['email']) ?><?= $c['company'] ? ' · ' . e($c['company']) : '' ?></div>
                        </td>
                        <td>
                            <?php foreach ($groupsOf[(int) $c['id']] ?? [] as $g): ?>
                                <span class="badge rounded-pill" style="background:<?= e($g['color']) ?>"><?= e($g['name']) ?></span>
                            <?php endforeach; ?>
                        </td>
                        <td><span class="badge text-bg-<?= e($statusClass[$c['status']] ?? 'secondary') ?>"><?= e(t(ucfirst($c['status']))) ?></span></td>
                        <td class="small"><?= e(human_date($c['created_at'], user_tz(), 'd M Y')) ?></td>
                        <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('compose?to=' . rawurlencode((string) $c['email']))) ?>" title="<?= e(t('Write to :email', ['email' => $c['email']])) ?>" aria-label="<?= e(t('Write to :email', ['email' => $c['email']])) ?>"><i class="bi bi-envelope"></i></a> <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('contacts/' . (int) $c['id'] . '/edit')) ?>"><?= e(t('Edit')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pages > 1): ?>
            <div class="card-footer"><?php $path = 'contacts'; require __DIR__ . '/../partials/pagination.php'; ?></div>
        <?php endif; ?>
    </div>
</form>
