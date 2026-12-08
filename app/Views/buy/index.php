<?php /** @var array $plans @var string $currency @var bool $ready @var int $picked */
$sel = (int) (old('plan_id', '') ?: $picked); $ed = old('edition', 'hosted'); ?>
<h1 class="h4 mb-1">Buy Temail</h1>
<p class="text-body-secondary">Pay securely with Paystack. Your license token appears as soon as the payment is confirmed.</p>
<?php if (!$ready): ?>
    <div class="alert alert-warning">Online payment is not switched on yet. Please contact us to buy.</div>
<?php elseif (!$plans): ?>
    <div class="empty"><i class="bi bi-tags"></i><h3>No plans on sale</h3><p class="mb-0">Please check back soon.</p></div>
<?php else: ?>
<form method="post" action="<?= e(url('buy')) ?>" class="vstack gap-3">
    <?= csrf_field() ?>
    <fieldset>
        <legend class="form-label">Plan</legend>
        <div class="vstack gap-2">
            <?php foreach ($plans as $p): ?>
                <label class="panel p-3 d-flex gap-3 align-items-start" style="cursor:pointer">
                    <input class="form-check-input mt-1" type="radio" name="plan_id" value="<?= (int) $p['id'] ?>" <?= $sel === (int) $p['id'] ? 'checked' : '' ?> required>
                    <span class="flex-grow-1">
                        <span class="fw-semibold"><?= e($p['name']) ?></span>
                        <span class="d-block small text-body-secondary">
                            <?= number_format((int) $p['max_contacts']) ?> contacts, <?= number_format((int) $p['max_emails_month']) ?> emails a month,
                            <?= $p['duration_days'] === null ? 'lifetime' : (int) $p['duration_days'] . ' days' ?>
                        </span>
                    </span>
                    <span class="fw-semibold"><?= e(\App\Services\PaymentRules::money(\App\Services\PaymentRules::toMinor($p['price']), $currency)) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <fieldset>
        <legend class="form-label">Where will you run it?</legend>
        <div class="form-check"><input class="form-check-input" type="radio" name="edition" id="ed1" value="hosted" <?= $ed !== 'selfhosted' ? 'checked' : '' ?>><label class="form-check-label" for="ed1">On Temail's servers <span class="text-body-secondary">(nothing to install)</span></label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="edition" id="ed2" value="selfhosted" <?= $ed === 'selfhosted' ? 'checked' : '' ?>><label class="form-check-label" for="ed2">On my own domain <span class="text-body-secondary">(you install it, for example at mail.yourdomain.com)</span></label></div>
    </fieldset>
    <div class="row g-3">
        <div class="col-sm-6"><label class="form-label" for="name">Your name</label><input class="form-control" id="name" name="name" value="<?= e(old('name')) ?>" maxlength="120" required autocomplete="name"></div>
        <div class="col-sm-6"><label class="form-label" for="email">Email</label><input class="form-control" id="email" type="email" name="email" value="<?= e(old('email')) ?>" maxlength="190" required autocomplete="email"></div>
    </div>
    <div style="max-width:16rem"><label class="form-label" for="coupon">Coupon code <span class="text-body-secondary">(optional)</span></label>
        <input class="form-control" id="coupon" name="coupon" value="<?= e(old('coupon')) ?>" maxlength="40" autocomplete="off" autocapitalize="characters"></div>
    <button class="btn btn-primary btn-lg" type="submit">Pay with Paystack</button>
    <p class="small text-body-secondary mb-0">You will be taken to Paystack to pay by card, bank transfer or USSD. We never see your card details.</p>
</form>
<?php endif; ?>
<p class="mt-4 mb-0 small"><a href="<?= e(url('login')) ?>">Already have a token? Sign in</a></p>
