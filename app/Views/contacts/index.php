<?php
/** @var array $contacts @var array $groupsOf @var array $groups @var array $filters @var int $total @var int $page @var int $pages @var int $allCount @var ?int $limit */
$query = array_filter(['q' => $filters['q'], 'status' => $filters['status'], 'group' => $filters['group'], 'sort' => $filters['sort'] !== 'newest' ? $filters['sort'] : ''], static fn($v) => $v !== '');
$returnQs = $query || $page > 1 ? '?' . http_build_query($query + ($page > 1 ? ['page' => $page] : [])) : '';
$statusClass = ['subscribed' => 'success', 'pending' => 'warning', 'unsubscribed' => 'secondary', 'bounced' => 'danger', 'complained' => 'danger', 'blocked' => 'dark'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Contacts
        <span class="badge text-bg-light border fs-6 align-middle"><?= number_format($allCount) ?><?= $limit !== null ? ' / ' . number_format($limit) : '' ?></span>
    </h1>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= e(url('contacts/export') . ($query ? '?' . http_build_query($query) : '')) ?>"><i class="bi bi-download"></i> Export</a>
        <a class="btn btn-outline-secondary" href="<?= e(url('contacts/import')) ?>"><i class="bi bi-upload"></i> Import CSV</a>
        <a class="btn btn-primary" href="<?= e(url('contacts/create')) ?>"><i class="bi bi-plus-lg"></i> Add contact</a>
    </div>
</div>

<form class="row g-2 mb-3" method="get" action="<?= e(url('contacts')) ?>">
    <div class="col-12 col-md-4">
        <input class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="Search name, email or company">
    </div>
    <div class="col-6 col-md-2">
        <select class="form-select" name="status" onchange="this.form.submit()">
            <option value="">Any status</option>
            <?php foreach (array_keys($statusClass) as $s): ?>
                <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-6 col-md-3">
        <select class="form-select" name="group" onchange="this.form.submit()">
            <option value="">Any group</option>
            <option value="none" <?= $filters['group'] === 'none' ? 'selected' : '' ?>>No group</option>
            <?php foreach ($groups as $g): ?>
                <option value="<?= (int) $g['id'] ?>" <?= $filters['group'] === (string) $g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?> (<?= (int) $g['total'] ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-6 col-md-2">
        <select class="form-select" name="sort" onchange="this.form.submit()">
            <?php foreach (['newest' => 'Newest', 'oldest' => 'Oldest', 'email' => 'Email A–Z', 'name' => 'Name A–Z'] as $k => $l): ?>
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
            <span class="small text-body-secondary me-auto"><span id="sel-count">0</span> selected · <?= number_format($total) ?> match<?= $total === 1 ? 'es' : '' ?></span>
            <select class="form-select form-select-sm w-auto" name="group_id" aria-label="Group">
                <option value="">Group…</option>
                <?php foreach ($groups as $g): ?><option value="<?= (int) $g['id'] ?>"><?= e($g['name']) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-outline-primary" name="action" value="add_group" disabled data-needs-selection>Add to group</button>
            <button class="btn btn-sm btn-outline-secondary" name="action" value="remove_group" disabled data-needs-selection>Remove from group</button>
            <button class="btn btn-sm btn-outline-secondary" name="action" value="unsubscribe" disabled data-needs-selection>Unsubscribe</button>
            <button class="btn btn-sm btn-outline-secondary" name="action" value="resubscribe" disabled data-needs-selection>Resubscribe</button>
            <button class="btn btn-sm btn-outline-danger" name="action" value="delete" disabled data-needs-selection data-confirm-click="Delete the selected contacts?">Delete</button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:2rem"><input class="form-check-input" type="checkbox" id="check-all" aria-label="Select all on this page"></th>
                        <th>Contact</th><th>Groups</th><th>Status</th><th>Added</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$contacts): ?>
                    <tr><td colspan="6" class="text-center text-body-secondary py-5">
                        <?= $total === 0 && $allCount === 0 ? 'No contacts yet. Add one or import a CSV file.' : 'No contacts match these filters.' ?>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($contacts as $c): ?>
                    <tr>
                        <td><input class="form-check-input row-check" type="checkbox" name="ids[]" value="<?= (int) $c['id'] ?>" aria-label="Select <?= e($c['email']) ?>"></td>
                        <td>
                            <div class="fw-semibold"><?= e(trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))) ?: '<span class="text-body-secondary">—</span>' ?></div>
                            <div class="small text-body-secondary"><?= e($c['email']) ?><?= $c['company'] ? ' · ' . e($c['company']) : '' ?></div>
                        </td>
                        <td>
                            <?php foreach ($groupsOf[(int) $c['id']] ?? [] as $g): ?>
                                <span class="badge rounded-pill" style="background:<?= e($g['color']) ?>"><?= e($g['name']) ?></span>
                            <?php endforeach; ?>
                        </td>
                        <td><span class="badge text-bg-<?= e($statusClass[$c['status']] ?? 'secondary') ?>"><?= e(ucfirst($c['status'])) ?></span></td>
                        <td class="small"><?= e(human_date($c['created_at'], user_tz(), 'd M Y')) ?></td>
                        <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('compose?to=' . rawurlencode((string) $c['email']))) ?>" title="Write to <?= e($c['email']) ?>" aria-label="Write to <?= e($c['email']) ?>"><i class="bi bi-envelope"></i></a> <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('contacts/' . (int) $c['id'] . '/edit')) ?>">Edit</a></td>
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
