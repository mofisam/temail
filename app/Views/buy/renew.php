<?php /** @var ?array $t @var ?array $plan @var array $plans @var bool $canRenew @var string $why @var bool $ready @var string $currency @var string $action @var ?string $raw @var string $name @var string $email @var string $appLayout @var array $lengths */
$lengths = $lengths ?? [];
$inApp = ($appLayout ?? '') === 'layouts/app';
$exp = $t['expires_at'] ?? null;
$left = $exp ? (int) floor((strtotime($exp . ' UTC') - time()) / 86400) : null;
$sel = (int) (old('plan_id', '') ?: ($plan['id'] ?? 0));
?>
<div class="<?= $inApp ? 'row justify-content-center' : '' ?>"><div class="<?= $inApp ? 'col-lg-8' : '' ?>">
<h1 class="h4 mb-3"><?= e(t('Renew your license')) ?></h1>
<?php if ($t): ?>
<div class="panel mb-3"><div class="panel-body small">
    <div class="d-flex flex-wrap justify-content-between gap-2">
        <div><span class="text-body-secondary"><?= e(t('Plan')) ?></span><br><strong><?= e($plan['name'] ?? '—') ?></strong></div>
        <div><span class="text-body-secondary"><?= e(t('Token')) ?></span><br><span class="font-monospace">••••-<?= e($t['token_hint']) ?></span></div>
        <div><span class="text-body-secondary"><?= e(t('Expires')) ?></span><br><strong><?= $exp ? e(human_date($exp, user_tz(), 'd M Y')) : e(t('Never')) ?></strong>
            <?php if ($left !== null): ?><span class="<?= $left < 0 ? 'text-danger' : ($left <= 14 ? 'text-warning-emphasis' : 'text-body-secondary') ?>"><?= e($left < 0 ? t('(expired :n days ago)', ['n' => abs($left)]) : t('(:n days left)', ['n' => $left])) ?></span><?php endif; ?></div>
    </div>
</div></div>
<?php endif; ?>

<?php if (!$canRenew): ?>
    <div class="alert alert-warning"><?= e($why) ?></div>
<?php elseif (!$ready): ?>
    <div class="alert alert-warning"><?= e(t('Online payment is not switched on yet. Please contact us to renew.')) ?></div>
<?php elseif (!$plans): ?>
    <div class="alert alert-warning"><?= e(t('No plan is on sale for renewal right now. Please contact us.')) ?></div>
<?php else: ?>
<form method="post" action="<?= e(url($action)) ?>" class="vstack gap-3">
    <?= csrf_field() ?>
    <?php if ($raw): ?><input type="hidden" name="token" value="<?= e($raw) ?>"><?php endif; ?>
    <fieldset>
        <legend class="form-label"><?= e(t('Renew for')) ?></legend>
        <div class="vstack gap-2">
            <?php foreach ($plans as $p): ?>
                <label class="panel p-3 d-flex gap-3 align-items-start" style="cursor:pointer">
                    <input class="form-check-input mt-1" type="radio" name="plan_id" value="<?= (int) $p['id'] ?>" <?= $sel === (int) $p['id'] ? 'checked' : '' ?> required>
                    <span class="flex-grow-1"><span class="fw-semibold"><?= e($p['name']) ?></span>
                        <span class="d-block small text-body-secondary"><?= e(t(':contacts contacts, :emails emails a month, team seats: :seats', ['contacts' => number_format((int) $p['max_contacts']), 'emails' => number_format((int) $p['max_emails_month']), 'seats' => (int) $p['max_team_members']]) . (count($lengths[(int) $p['id']] ?? []) > 1 ? '' : t(', adds :n days', ['n' => (int) $p['duration_days']]))) ?></span></span>
                    <span class="fw-semibold text-end">
                        <?php $opts = $lengths[(int) $p['id']] ?? []; ?>
                        <?php if (count($opts) > 1): ?>
                            <select class="form-select form-select-sm" name="term[<?= (int) $p['id'] ?>]" aria-label="<?= e(t('Length for :name', ['name' => $p['name']])) ?>">
                                <?php foreach ($opts as $o): ?>
                                    <option value="<?= (int) $o['days'] ?>" <?= $o['base'] ? 'selected' : '' ?>><?= e(t('Add :label: :price', ['label' => $o['label'], 'price' => \App\Services\PaymentRules::money($o['minor'], $currency)]) . ($o['save'] > 0 ? ' ' . t('(save :n%)', ['n' => $o['save']]) : '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <?= e(\App\Services\PaymentRules::money(\App\Services\PaymentRules::toMinor($p['price']), $currency)) ?>
                        <?php endif; ?>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="form-text"><?= e(t('The days are added after your current expiry date, so renewing early loses nothing. Choosing a different plan changes your limits from now on.')) ?></div>
    </fieldset>
    <?php if ($inApp): ?>
        <input type="hidden" name="name" value="<?= e($name) ?>"><input type="hidden" name="email" value="<?= e($email) ?>">
        <p class="small text-body-secondary mb-0"><?= e(t('The receipt goes to :email.', ['email' => $email])) ?></p>
    <?php else: ?>
        <div class="row g-3">
            <div class="col-sm-6"><label class="form-label" for="n"><?= e(t('Your name')) ?></label><input class="form-control" id="n" name="name" value="<?= e($name) ?>" maxlength="120" required autocomplete="name"></div>
            <div class="col-sm-6"><label class="form-label" for="e"><?= e(t('Email')) ?></label><input class="form-control" id="e" type="email" name="email" value="<?= e($email) ?>" maxlength="190" required autocomplete="email"></div>
        </div>
    <?php endif; ?>
    <div style="max-width:16rem"><label class="form-label" for="coupon"><?= e(t('Coupon code')) ?> <span class="text-body-secondary"><?= e(t('(optional)')) ?></span></label>
        <input class="form-control" id="coupon" name="coupon" value="<?= e(old('coupon')) ?>" maxlength="40" autocomplete="off" autocapitalize="characters"></div>
    <button class="btn btn-primary btn-lg" type="submit"><?= e(t('Pay with Paystack')) ?></button>
    <p class="small text-body-secondary mb-0"><?= e(t('You pay on Paystack by card, bank transfer or USSD. We never see your card details.')) ?></p>
</form>
<?php endif; ?>
<?php if ($inApp): ?><p class="mt-3"><a href="<?= e(url('license')) ?>" class="text-decoration-none"><i class="bi bi-chevron-left"></i> <?= e(t('License')) ?></a></p><?php endif; ?>
</div></div>
