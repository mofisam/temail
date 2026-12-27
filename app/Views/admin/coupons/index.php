<?php /** @var array $coupons @var array $plans @var string $currency */
use App\Services\CouponRules; ?>
<h1 class="h4 mb-3"><?= e(t('Coupons')) ?></h1>
<div class="card mb-4">
    <div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th><?= e(t('Code')) ?></th><th><?= e(t('Discount')) ?></th><th><?= e(t('Plan')) ?></th><th><?= e(t('Used')) ?></th><th><?= e(t('Expires')) ?></th><th><?= e(t('Referrer')) ?></th><th></th></tr></thead>
        <tbody>
        <?php if (!$coupons): ?><tr><td colspan="7" class="text-body-secondary p-4"><?= e(t('No coupons yet. Create one below and share the code with a buyer.')) ?></td></tr><?php endif; ?>
        <?php foreach ($coupons as $c): ?>
            <tr>
                <td><code class="user-select-all"><?= e($c['code']) ?></code> <?= (int) $c['is_active'] === 1 ? '' : '<span class="badge text-bg-secondary">' . e(t('Disabled')) . '</span>' ?>
                    <?php if ($c['note']): ?><div class="small text-body-secondary"><?= e($c['note']) ?></div><?php endif; ?></td>
                <td><?= e(CouponRules::describe($c, $currency)) ?></td>
                <td><?= e($c['plan_name'] ?? t('Any plan')) ?></td>
                <td><?= $c['max_uses'] !== null ? e(t(':n of :max', ['n' => (int) $c['uses'], 'max' => (int) $c['max_uses']])) : (int) $c['uses'] ?></td>
                <td><?= $c['expires_at'] ? e(human_date($c['expires_at'], 'UTC', 'j M Y')) : '—' ?></td>
                <td>
                    <?php if (($c['referrer_name'] ?? null)): ?>
                        <div><?= e($c['referrer_name']) ?></div>
                        <div class="small text-body-secondary"><?= e(t('Brought in :amount', ['amount' => \App\Services\PaymentRules::money((int) ($c['revenue_minor'] ?? 0), $currency)])) ?><?php if (($c['commission_percent'] ?? null) !== null): ?> · <?= e(t('Owed :amount (:pc%)', ['amount' => \App\Services\PaymentRules::money(\App\Services\ReferralRules::commissionMinor((int) ($c['revenue_minor'] ?? 0), (float) ($c['commission_percent'] ?? null)), $currency), 'pc' => rtrim(rtrim(number_format((float) ($c['commission_percent'] ?? null), 2), '0'), '.')])) ?><?php endif; ?></div>
                        <div class="small"><?= e(t('Link:')) ?> <span class="user-select-all"><?= e(url('buy') . '?ref=' . $c['code']) ?></span></div>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                    <form class="d-inline" method="post" action="<?= e(url('admin/coupons/' . (int) $c['id'] . '/toggle')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><?= e((int) $c['is_active'] === 1 ? t('Disable') : t('Enable')) ?></button></form>
                    <?php if ((int) $c['uses'] === 0): ?>
                    <form class="d-inline" method="post" action="<?= e(url('admin/coupons/' . (int) $c['id'] . '/delete')) ?>" data-confirm="<?= e(t('Delete this coupon?')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><?= e(t('Delete')) ?></button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<form class="card" method="post" action="<?= e(url('admin/coupons')) ?>">
    <?= csrf_field() ?>
    <div class="card-header"><?= e(t('New coupon')) ?></div>
    <div class="card-body"><div class="row g-3">
        <div class="col-md-4"><label class="form-label" for="code"><?= e(t('Code')) ?></label><input class="form-control" id="code" name="code" value="<?= e(old('code')) ?>" maxlength="40" required placeholder="LAUNCH20" autocapitalize="characters"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="kind"><?= e(t('Type')) ?></label>
            <select class="form-select" id="kind" name="kind"><option value="percent"><?= e(t('Percent off')) ?></option><option value="fixed"><?= e(t('Amount off (:cur)', ['cur' => $currency])) ?></option></select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="value"><?= e(t('Value')) ?></label><input class="form-control" id="value" name="value" type="number" step="0.01" min="0.01" value="<?= e(old('value')) ?>" required></div>
        <div class="col-md-3"><label class="form-label" for="plan"><?= e(t('Works on')) ?></label>
            <select class="form-select" id="plan" name="plan_id"><option value=""><?= e(t('Any plan')) ?></option><?php foreach ($plans as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-3"><label class="form-label" for="max"><?= e(t('Maximum uses')) ?></label><input class="form-control" id="max" name="max_uses" type="number" min="1" placeholder="<?= e(t('Unlimited')) ?>"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="exp"><?= e(t('Last day')) ?></label><input class="form-control" id="exp" name="expires" type="date"></div>
        <div class="col-md-6"><label class="form-label" for="note"><?= e(t('Note to yourself')) ?></label><input class="form-control" id="note" name="note" maxlength="190" placeholder="<?= e(t('Who is this for?')) ?>"></div>
        <div class="col-12"><hr class="my-1"><div class="small text-body-secondary"><?= e(t('Referral code (optional): fill this in when the code is for someone who brings you customers.')) ?></div></div>
        <div class="col-md-4"><label class="form-label" for="rname"><?= e(t('Referrer name')) ?></label><input class="form-control" id="rname" name="referrer_name" maxlength="120" value="<?= e(old('referrer_name')) ?>"></div>
        <div class="col-md-5"><label class="form-label" for="remail"><?= e(t('Referrer email')) ?></label><input class="form-control" id="remail" name="referrer_email" type="email" maxlength="190" value="<?= e(old('referrer_email')) ?>"></div>
        <div class="col-md-3"><label class="form-label" for="rpc"><?= e(t('Commission (%)')) ?></label><input class="form-control" id="rpc" name="commission_percent" type="number" step="0.01" min="0" max="50" value="<?= e(old('commission_percent')) ?>"></div>
    </div></div>
    <div class="card-footer"><button class="btn btn-primary"><?= e(t('Create coupon')) ?></button></div>
</form>
