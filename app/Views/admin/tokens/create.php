<?php /** @var array $plans */ ?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <h1 class="h4 mb-3"><?= e(t('Generate tokens')) ?></h1>
        <?php if (!$plans): ?>
            <div class="alert alert-warning"><?= th('No active plans. :link first.', ['link' => '<a href="' . e(url('admin/plans')) . '" class="alert-link">' . e(t('Create a plan')) . '</a>']) ?></div>
        <?php else: ?>
        <form class="card" method="post" action="<?= e(url('admin/tokens')) ?>">
            <?= csrf_field() ?>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label" for="plan_id"><?= e(t('Plan')) ?></label>
                        <select class="form-select" id="plan_id" name="plan_id" required>
                            <?php foreach ($plans as $p): ?>
                                <option value="<?= (int) $p['id'] ?>" <?= old('plan_id') === (string) $p['id'] ? 'selected' : '' ?>>
                                    <?= e($p['name']) ?> — <?= number_format((float) $p['price'], 2) ?>,
                                    <?= $p['duration_days'] === null ? e(t('lifetime')) : e(t(':n days', ['n' => (int) $p['duration_days']])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="grant_type"><?= e(t('How is it granted?')) ?></label>
                        <select class="form-select" id="grant_type" name="grant_type" required>
                            <?php foreach (['paid' => 'Paid', 'granted' => 'Granted (free)', 'trial' => 'Trial'] as $v => $l): ?>
                                <option value="<?= e($v) ?>" <?= old('grant_type') === $v ? 'selected' : '' ?>><?= e(t($l)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="edition"><?= e(t('Where will it be used?')) ?></label>
                        <select class="form-select" id="edition" name="edition">
                            <option value="hosted" <?= old('edition') !== 'selfhosted' ? 'selected' : '' ?>><?= e(t('On your hosted site (this one)')) ?></option>
                            <option value="selfhosted" <?= old('edition') === 'selfhosted' ? 'selected' : '' ?>><?= e(t("In a customer's own installation (self-hosted)")) ?></option>
                        </select>
                        <div class="form-text"><?= e(t('A token only works in the edition it was made for.')) ?></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="issued_to"><?= e(t('Issued to (name or email)')) ?></label>
                        <input class="form-control" id="issued_to" name="issued_to" value="<?= old('issued_to') ?>" maxlength="190">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="payment_ref"><?= e(t('Payment reference')) ?></label>
                        <input class="form-control" id="payment_ref" name="payment_ref" value="<?= old('payment_ref') ?>" maxlength="120">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="quantity"><?= e(t('How many tokens?')) ?></label>
                        <input class="form-control" id="quantity" type="number" name="quantity" min="1" max="100" value="<?= old('quantity', '1') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="max_activations"><?= e(t('Domains per token')) ?></label>
                        <input class="form-control" id="max_activations" type="number" name="max_activations" min="1" max="50" value="<?= old('max_activations', '1') ?>" required>
                        <div class="form-text"><?= e(t('1 = locked to a single domain.')) ?></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes"><?= e(t('Internal notes')) ?></label>
                        <input class="form-control" id="notes" name="notes" value="<?= old('notes') ?>" maxlength="255">
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a class="btn btn-outline-secondary" href="<?= e(url('admin/tokens')) ?>"><?= e(t('Cancel')) ?></a>
                <button class="btn btn-primary" type="submit"><i class="bi bi-key"></i> <?= e(t('Generate')) ?></button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
