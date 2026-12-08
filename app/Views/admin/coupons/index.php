<?php /** @var array $coupons @var array $plans @var string $currency */
use App\Services\CouponRules; ?>
<h1 class="h4 mb-3">Coupons</h1>
<div class="card mb-4">
    <div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Code</th><th>Discount</th><th>Plan</th><th>Used</th><th>Expires</th><th></th></tr></thead>
        <tbody>
        <?php if (!$coupons): ?><tr><td colspan="6" class="text-body-secondary p-4">No coupons yet. Create one below and share the code with a buyer.</td></tr><?php endif; ?>
        <?php foreach ($coupons as $c): ?>
            <tr>
                <td><code class="user-select-all"><?= e($c['code']) ?></code> <?= (int) $c['is_active'] === 1 ? '' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                    <?php if ($c['note']): ?><div class="small text-body-secondary"><?= e($c['note']) ?></div><?php endif; ?></td>
                <td><?= e(CouponRules::describe($c, $currency)) ?></td>
                <td><?= e($c['plan_name'] ?? 'Any plan') ?></td>
                <td><?= (int) $c['uses'] ?><?= $c['max_uses'] !== null ? ' of ' . (int) $c['max_uses'] : '' ?></td>
                <td><?= $c['expires_at'] ? e(date('j M Y', strtotime($c['expires_at'] . ' UTC'))) : '—' ?></td>
                <td class="text-end text-nowrap">
                    <form class="d-inline" method="post" action="<?= e(url('admin/coupons/' . (int) $c['id'] . '/toggle')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><?= (int) $c['is_active'] === 1 ? 'Disable' : 'Enable' ?></button></form>
                    <?php if ((int) $c['uses'] === 0): ?>
                    <form class="d-inline" method="post" action="<?= e(url('admin/coupons/' . (int) $c['id'] . '/delete')) ?>" data-confirm="Delete this coupon?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Delete</button></form>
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
    <div class="card-header">New coupon</div>
    <div class="card-body"><div class="row g-3">
        <div class="col-md-4"><label class="form-label" for="code">Code</label><input class="form-control" id="code" name="code" value="<?= e(old('code')) ?>" maxlength="40" required placeholder="LAUNCH20" autocapitalize="characters"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="kind">Type</label>
            <select class="form-select" id="kind" name="kind"><option value="percent">Percent off</option><option value="fixed">Amount off (<?= e($currency) ?>)</option></select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="value">Value</label><input class="form-control" id="value" name="value" type="number" step="0.01" min="0.01" value="<?= e(old('value')) ?>" required></div>
        <div class="col-md-3"><label class="form-label" for="plan">Works on</label>
            <select class="form-select" id="plan" name="plan_id"><option value="">Any plan</option><?php foreach ($plans as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-3"><label class="form-label" for="max">Maximum uses</label><input class="form-control" id="max" name="max_uses" type="number" min="1" placeholder="Unlimited"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="exp">Last day</label><input class="form-control" id="exp" name="expires" type="date"></div>
        <div class="col-md-6"><label class="form-label" for="note">Note to yourself</label><input class="form-control" id="note" name="note" maxlength="190" placeholder="Who is this for?"></div>
    </div></div>
    <div class="card-footer"><button class="btn btn-primary">Create coupon</button></div>
</form>
