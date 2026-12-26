<?php
/** @var array $plans @var array $terms */
$fields = function (array $p = [], array $extra = [], string $id = 'new'): void { ?>
    <div class="row g-2">
        <div class="col-12 col-md-4">
            <label class="form-label small mb-0"><?= e(t('Name')) ?></label>
            <input class="form-control form-control-sm" name="name" value="<?= e($p['name'] ?? '') ?>" required maxlength="80">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0"><?= e(t('Price')) ?></label>
            <input class="form-control form-control-sm" name="price" type="number" step="0.01" min="0" value="<?= e($p['price'] ?? '0.00') ?>" required>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0"><?= e(t('Days')) ?> <span class="text-body-secondary"><?= e(t('(blank = lifetime)')) ?></span></label>
            <input class="form-control form-control-sm" name="duration_days" type="number" min="1" value="<?= e($p['duration_days'] ?? '') ?>">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0"><?= e(t('Max contacts')) ?></label>
            <input class="form-control form-control-sm" name="max_contacts" type="number" min="0" value="<?= e($p['max_contacts'] ?? 1000) ?>" required>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0"><?= e(t('Emails / month')) ?></label>
            <input class="form-control form-control-sm" name="max_emails_month" type="number" min="0" value="<?= e($p['max_emails_month'] ?? 5000) ?>" required>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0"><?= e(t('SMTP accounts')) ?></label>
            <input class="form-control form-control-sm" name="max_smtp_accounts" type="number" min="0" value="<?= e($p['max_smtp_accounts'] ?? 1) ?>" required>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-0"><?= e(t('Team members')) ?></label>
            <input class="form-control form-control-sm" name="max_team_members" type="number" min="0" value="<?= e($p['max_team_members'] ?? 1) ?>" required>
        </div>
    </div>
    <div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="allow_selfhost" value="1" id="sh-<?= e($id) ?>" <?= !empty($p['allow_selfhost']) ? 'checked' : '' ?>>
        <label class="form-check-label" for="sh-<?= e($id) ?>"><?= e(t('Can be self-hosted')) ?> <span class="text-body-secondary small"><?= e(t('(buyers may install it on their own domain; leave off to keep this plan on your servers only)')) ?></span></label></div>
    <div class="mt-3" id="terms-<?= e($id) ?>" data-repeat data-max="6">
        <div class="small fw-semibold"><?= e(t('Other lengths and their prices')) ?> <span class="text-body-secondary fw-normal"><?= e(t('(optional)')) ?></span></div>
        <div class="form-text mb-2"><?= e(t("The price and days above are the plan's main length. Add other lengths a buyer can choose, each with its own price, for example 365 days at a lower yearly price.")) ?></div>
        <div data-repeat-rows>
            <?php foreach ($extra ?: [[], []] as $t): ?>
                <div class="row g-2 mb-1" data-repeat-row>
                    <div class="col-5 col-md-3"><input class="form-control form-control-sm" name="term_days[]" type="number" min="1" max="36500" placeholder="<?= e(t('Days, e.g. 365')) ?>" aria-label="<?= e(t('Days')) ?>" value="<?= e($t['days'] ?? '') ?>"></div>
                    <div class="col-5 col-md-3"><input class="form-control form-control-sm" name="term_price[]" type="number" step="0.01" min="0" placeholder="<?= e(t('Price')) ?>" aria-label="<?= e(t('Price for these days')) ?>" value="<?= e($t['price'] ?? '') ?>"></div>
                    <div class="col-2"><button class="btn btn-sm btn-outline-secondary" type="button" data-repeat-remove aria-label="<?= e(t('Remove this length')) ?>"><i class="bi bi-x-lg"></i></button></div>
                </div>
            <?php endforeach; ?>
        </div>
        <template>
            <div class="row g-2 mb-1" data-repeat-row>
                <div class="col-5 col-md-3"><input class="form-control form-control-sm" name="term_days[]" type="number" min="1" max="36500" placeholder="<?= e(t('Days, e.g. 365')) ?>" aria-label="<?= e(t('Days')) ?>"></div>
                <div class="col-5 col-md-3"><input class="form-control form-control-sm" name="term_price[]" type="number" step="0.01" min="0" placeholder="<?= e(t('Price')) ?>" aria-label="<?= e(t('Price for these days')) ?>"></div>
                <div class="col-2"><button class="btn btn-sm btn-outline-secondary" type="button" data-repeat-remove aria-label="<?= e(t('Remove this length')) ?>"><i class="bi bi-x-lg"></i></button></div>
            </div>
        </template>
        <button class="btn btn-sm btn-outline-primary mt-1" type="button" data-repeat-add="#terms-<?= e($id) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('Add another length')) ?></button>
    </div>
<?php };
?>
<h1 class="h4 mb-3"><?= e(t('Plans')) ?></h1>

<?php foreach ($plans as $p): ?>
    <form class="card mb-3" method="post" action="<?= e(url('admin/plans/' . (int) $p['id'])) ?>">
        <?= csrf_field() ?>
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><?= e($p['name']) ?> <?= !empty($p['allow_selfhost']) ? '<span class="badge text-bg-info">' . e(t('Self-host OK')) . '</span>' : '<span class="badge text-bg-light border">' . e(t('Hosted only')) . '</span>' ?> <?= (int) $p['is_active'] === 1 ? '<span class="badge text-bg-success">' . e(t('Active')) . '</span>' : '<span class="badge text-bg-secondary">' . e(t('Disabled')) . '</span>' ?></span>
        </div>
        <div class="card-body"><?php $fields($p, $terms[(int) $p['id']] ?? [], (string) (int) $p['id']); ?></div>
        <div class="card-footer d-flex gap-2">
            <button class="btn btn-sm btn-primary"><?= e(t('Save')) ?></button>
            <button class="btn btn-sm btn-outline-secondary" formaction="<?= e(url('admin/plans/' . (int) $p['id'] . '/toggle')) ?>">
                <?= e((int) $p['is_active'] === 1 ? t('Disable') : t('Enable')) ?>
            </button>
        </div>
    </form>
<?php endforeach; ?>

<form class="card border-primary" method="post" action="<?= e(url('admin/plans')) ?>">
    <?= csrf_field() ?>
    <div class="card-header"><?= e(t('New plan')) ?></div>
    <div class="card-body"><?php $fields(); ?></div>
    <div class="card-footer"><button class="btn btn-sm btn-primary"><?= e(t('Create plan')) ?></button></div>
</form>
