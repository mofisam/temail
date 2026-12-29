<?php /** @var array $plans @var string $currency @var bool $ready @var int $picked @var array $lengths */
$lengths = $lengths ?? [];
$sel = (int) (old('plan_id', '') ?: $picked); $ed = old('edition', 'hosted'); ?>
<h1 class="h4 mb-1"><?= e(t('Buy TEmailBox')) ?></h1>
<p class="text-body-secondary"><?= e(t('Pay securely with Paystack. Your license token appears as soon as the payment is confirmed.')) ?></p>
<?php if (!$ready): ?>
    <div class="alert alert-warning"><?= e(t('Online payment is not switched on yet. Please contact us to buy.')) ?></div>
<?php elseif (!$plans): ?>
    <div class="empty"><i class="bi bi-tags"></i><h3><?= e(t('No plans on sale')) ?></h3><p class="mb-0"><?= e(t('Please check back soon.')) ?></p></div>
<?php else: ?>
<form method="post" action="<?= e(url('buy')) ?>" class="vstack gap-3">
    <?= csrf_field() ?>
    <fieldset>
        <legend class="form-label"><?= e(t('Plan')) ?></legend>
        <div class="vstack gap-2">
            <?php foreach ($plans as $p): ?>
                <label class="panel p-3 d-flex gap-3 align-items-start" style="cursor:pointer">
                    <input class="form-check-input mt-1" type="radio" name="plan_id" data-selfhost="<?= !empty($p['allow_selfhost']) ? 1 : 0 ?>" value="<?= (int) $p['id'] ?>" <?= $sel === (int) $p['id'] ? 'checked' : '' ?> required>
                    <span class="flex-grow-1">
                        <span class="fw-semibold"><?= e($p['name']) ?></span><?= empty($p['allow_selfhost']) ? ' <span class="badge text-bg-light border" title="' . e(t('This plan runs on our servers only')) . '">' . e(t('Hosted only')) . '</span>' : '' ?>
                        <span class="d-block small text-body-secondary">
                            <?= e(t(':contacts contacts, :emails emails a month,', ['contacts' => number_format((int) $p['max_contacts']), 'emails' => number_format((int) $p['max_emails_month'])])) ?>
                            <?= e($p['duration_days'] === null ? t('lifetime') : (count($lengths[(int) $p['id']] ?? []) > 1 ? t('pick 1 of :n lengths', ['n' => count($lengths[(int) $p['id']])]) : t(':n days', ['n' => (int) $p['duration_days']]))) ?>
                        </span>
                    </span>
                    <span class="fw-semibold text-end">
                        <?php $opts = $lengths[(int) $p['id']] ?? []; ?>
                        <?php if (count($opts) > 1): ?>
                            <span class="d-block small text-body-secondary fw-normal"><?= e(t('Choose length')) ?></span>
                            <select class="form-select form-select-sm" name="term[<?= (int) $p['id'] ?>]" aria-label="<?= e(t('Length for :name', ['name' => $p['name']])) ?>">
                                <?php $pick = (int) old('term_' . $p['id'], '0'); foreach ($opts as $o): ?>
                                    <option value="<?= (int) $o['days'] ?>" <?= ($pick ? $pick === (int) $o['days'] : $o['base']) ? 'selected' : '' ?>><?= e($o['label'] . ': ' . \App\Services\PaymentRules::money($o['minor'], $currency) . ($o['save'] > 0 ? ' ' . t('(save :n%)', ['n' => $o['save']]) : '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <?= e(\App\Services\PaymentRules::money(\App\Services\PaymentRules::toMinor($p['price']), $currency)) ?>
                        <?php endif; ?>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <fieldset>
        <legend class="form-label"><?= e(t('Where will you run it?')) ?></legend>
        <div class="form-check"><input class="form-check-input" type="radio" name="edition" id="ed1" value="hosted" <?= $ed !== 'selfhosted' ? 'checked' : '' ?>><label class="form-check-label" for="ed1"><?= e(t('On TEmailBox\'s servers')) ?> <span class="text-body-secondary"><?= e(t('(nothing to install)')) ?></span></label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="edition" id="ed2" value="selfhosted" <?= $ed === 'selfhosted' ? 'checked' : '' ?>><label class="form-check-label" for="ed2"><?= e(t('On my own domain')) ?> <span class="text-body-secondary"><?= e(t('(you install it, for example at mail.yourdomain.com; plans marked "Hosted only" are not available this way)')) ?></span></label></div>
    </fieldset>
    <div class="row g-3">
        <div class="col-sm-6"><label class="form-label" for="name"><?= e(t('Your name')) ?></label><input class="form-control" id="name" name="name" value="<?= e(old('name')) ?>" maxlength="120" required autocomplete="name"></div>
        <div class="col-sm-6"><label class="form-label" for="email"><?= e(t('Email')) ?></label><input class="form-control" id="email" type="email" name="email" value="<?= e(old('email')) ?>" maxlength="190" required autocomplete="email"></div>
    </div>
    <div style="max-width:16rem"><label class="form-label" for="coupon"><?= e(t('Coupon code')) ?> <span class="text-body-secondary"><?= e(t('(optional)')) ?></span></label>
        <input class="form-control" id="coupon" name="coupon" value="<?= e(old('coupon') ?: ($refCode ?? '')) ?>" maxlength="40" autocomplete="off" autocapitalize="characters"></div>
    <button class="btn btn-primary btn-lg" type="submit"><?= e(t('Pay with Paystack')) ?></button>
    <p class="small text-body-secondary mb-0"><?= e(t('You will be taken to Paystack to pay by card, bank transfer or USSD. We never see your card details.')) ?></p>
</form>
<?php endif; ?>
<p class="mt-4 mb-0 small"><a href="<?= e(url('login')) ?>"><?= e(t('Already have a token? Sign in')) ?></a></p>
