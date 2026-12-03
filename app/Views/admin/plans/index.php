<?php
/** @var array $plans */
$fields = function (array $p = []): void { ?>
    <div class="row g-2">
        <div class="col-12 col-md-4">
            <label class="form-label small mb-0">Name</label>
            <input class="form-control form-control-sm" name="name" value="<?= e($p['name'] ?? '') ?>" required maxlength="80">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0">Price</label>
            <input class="form-control form-control-sm" name="price" type="number" step="0.01" min="0" value="<?= e($p['price'] ?? '0.00') ?>" required>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0">Days <span class="text-body-secondary">(blank = lifetime)</span></label>
            <input class="form-control form-control-sm" name="duration_days" type="number" min="1" value="<?= e($p['duration_days'] ?? '') ?>">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0">Max contacts</label>
            <input class="form-control form-control-sm" name="max_contacts" type="number" min="0" value="<?= e($p['max_contacts'] ?? 1000) ?>" required>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0">Emails / month</label>
            <input class="form-control form-control-sm" name="max_emails_month" type="number" min="0" value="<?= e($p['max_emails_month'] ?? 5000) ?>" required>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0">SMTP accounts</label>
            <input class="form-control form-control-sm" name="max_smtp_accounts" type="number" min="0" value="<?= e($p['max_smtp_accounts'] ?? 1) ?>" required>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0">Team members</label>
            <input class="form-control form-control-sm" name="max_team_members" type="number" min="0" value="<?= e($p['max_team_members'] ?? 1) ?>" required>
        </div>
    </div>
<?php };
?>
<h1 class="h4 mb-3">Plans</h1>

<?php foreach ($plans as $p): ?>
    <form class="card mb-3" method="post" action="<?= e(url('admin/plans/' . (int) $p['id'])) ?>">
        <?= csrf_field() ?>
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><?= e($p['name']) ?> <?= (int) $p['is_active'] === 1 ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?></span>
        </div>
        <div class="card-body"><?php $fields($p); ?></div>
        <div class="card-footer d-flex gap-2">
            <button class="btn btn-sm btn-primary">Save</button>
            <button class="btn btn-sm btn-outline-secondary" formaction="<?= e(url('admin/plans/' . (int) $p['id'] . '/toggle')) ?>">
                <?= (int) $p['is_active'] === 1 ? 'Disable' : 'Enable' ?>
            </button>
        </div>
    </form>
<?php endforeach; ?>

<form class="card border-primary" method="post" action="<?= e(url('admin/plans')) ?>">
    <?= csrf_field() ?>
    <div class="card-header">New plan</div>
    <div class="card-body"><?php $fields(); ?></div>
    <div class="card-footer"><button class="btn btn-sm btn-primary">Create plan</button></div>
</form>
