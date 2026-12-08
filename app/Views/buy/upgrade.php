<?php /** @var ?array $t @var ?array $plan @var array $options @var int $days @var string $why @var bool $ready @var string $currency */
use App\Services\PaymentRules as R;
$exp = $t['expires_at'] ?? null; ?>
<div class="row justify-content-center"><div class="col-lg-8">
<h1 class="h4 mb-3">Upgrade your plan</h1>
<?php if ($t): ?>
<div class="panel mb-3"><div class="panel-body small d-flex flex-wrap justify-content-between gap-2">
    <div><span class="text-body-secondary">Current plan</span><br><strong><?= e($plan['name'] ?? '—') ?></strong></div>
    <div><span class="text-body-secondary">Ends</span><br><strong><?= $exp ? e(human_date($exp, user_tz(), 'd M Y')) : 'Never' ?></strong> <span class="text-body-secondary">(<?= (int) $days ?> day<?= $days === 1 ? '' : 's' ?> left)</span></div>
</div></div>
<?php endif; ?>
<?php if (!$options): ?>
    <div class="alert alert-warning"><?= e($why !== '' ? $why : 'There is no bigger plan to upgrade to right now.') ?></div>
<?php elseif (!$ready): ?>
    <div class="alert alert-warning">Online payment is not switched on yet. Please contact us to upgrade.</div>
<?php else: ?>
<p class="text-body-secondary">You pay only the difference for the days you have left. Your end date does not change, and the bigger limits start as soon as the payment is confirmed.</p>
<form method="post" action="<?= e(url('license/upgrade')) ?>" class="vstack gap-3">
    <?= csrf_field() ?>
    <div class="vstack gap-2">
    <?php foreach ($options as $i => $o): $p = $o['plan']; ?>
        <label class="panel d-flex justify-content-between align-items-center gap-3 p-3" style="cursor:pointer">
            <span><input class="form-check-input me-2" type="radio" name="plan_id" value="<?= (int) $p['id'] ?>" <?= $i === 0 ? 'checked' : '' ?> required>
                <strong><?= e($p['name']) ?></strong>
                <span class="small text-body-secondary d-block ms-4"><?= number_format((int) $p['max_contacts']) ?> contacts · <?= number_format((int) $p['max_emails_month']) ?> emails a month · <?= (int) $p['max_team_members'] ?> team seat<?= (int) $p['max_team_members'] === 1 ? '' : 's' ?></span></span>
            <span class="fw-semibold text-nowrap">Pay <?= e(R::money((int) $o['minor'], $currency)) ?></span>
        </label>
    <?php endforeach; ?>
    </div>
    <button class="btn btn-primary btn-lg" type="submit">Pay with Paystack</button>
    <p class="small text-body-secondary mb-0">The price is calculated again when you pay. You pay on Paystack by card, bank transfer or USSD.</p>
</form>
<?php endif; ?>
<p class="mt-3"><a href="<?= e(url('license')) ?>" class="text-decoration-none"><i class="bi bi-chevron-left"></i> License</a></p>
</div></div>
