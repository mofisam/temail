<?php /** @var array $rows @var string $status @var array $sum @var bool $configured @var bool $testMode @var string $webhook @var string $currency */ $tz = user_tz(); ?>
<h1 class="h4 mb-3"><?= e(t('Payments')) ?></h1>
<?php if (!$configured): ?>
    <div class="alert alert-warning"><?= th(':bold Add your secret key to the :env file in the project folder (not in a web-reachable file):', ['bold' => '<strong>' . e(t('Paystack is not set up.')) . '</strong>', 'env' => '<code>.env</code>']) ?>
        <pre class="mb-0 mt-2">PAYSTACK_SECRET_KEY="sk_live_xxx"
PAYSTACK_CURRENCY="NGN"</pre></div>
<?php else: ?>
    <div class="panel p-3 mb-3 small">
        <?php if ($testMode): ?><span class="badge text-bg-warning me-2"><?= e(t('Test mode')) ?></span><?= e(t('You are using a test key. No real money moves.')) ?><br><?php endif; ?>
        <?= e(t('Webhook address for Paystack (Settings, API Keys & Webhooks):')) ?> <code class="user-select-all"><?= e($webhook) ?></code>
    </div>
<?php endif; ?>
<?php if ($sum): ?>
    <div class="kpis">
        <?php foreach ($sum as $s): ?><div class="kpi"><span class="v"><?= e(\App\Services\PaymentRules::money((int) $s['total'], (string) $s['currency'])) ?></span><span class="k"><?= e(t(':n paid order(s)', ['n' => (int) $s['n']])) ?> (<?= e($s['currency']) ?>)</span></div><?php endforeach; ?>
    </div>
<?php endif; ?>
<nav class="subnav" aria-label="<?= e(t('Filter')) ?>"><?php foreach (['' => 'All', 'paid' => 'Paid', 'pending' => 'Pending', 'failed' => 'Failed', 'refunded' => 'Refunded'] as $k => $l): ?><a class="<?= $status === $k ? 'active' : '' ?>" href="<?= e(url('admin/payments') . ($k ? '?status=' . $k : '')) ?>"><?= e(t($l)) ?></a><?php endforeach; ?></nav>
<?php if (!$rows): ?>
    <div class="panel"><div class="empty"><i class="bi bi-credit-card"></i><h3><?= e(t('No payments yet')) ?></h3><p class="mb-0"><?= th('Orders appear here when someone starts a checkout on :link.', ['link' => '<a href="' . e(url('buy')) . '">/buy</a>']) ?></p></div></div>
<?php else: ?>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th><?= e(t('Date')) ?></th><th><?= e(t('Buyer')) ?></th><th><?= e(t('Plan')) ?></th><th><?= e(t('Where')) ?></th><th class="text-end"><?= e(t('Amount')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Token')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td class="small"><?= e(human_date($r['created_at'], $tz)) ?><div class="text-body-secondary font-monospace"><?= e($r['reference']) ?></div></td>
            <td><?= e($r['buyer_name']) ?><div class="small text-body-secondary"><?= e($r['email']) ?></div></td>
            <td><?= e($r['plan_name']) ?><?= !empty($r['term_days']) ? ' <span class="small text-body-secondary">(' . e(\App\Services\PlanTerms::label((int) $r['term_days'])) . ')</span>' : '' ?></td>
            <td class="small"><?= $r['edition'] === 'selfhosted' ? t('Own domain') : t('Hosted') ?></td>
            <td class="text-end"><?= e(\App\Services\PaymentRules::money((int) $r['amount_minor'], (string) $r['currency'])) ?></td>
            <td><?= status_badge((string) $r['status']) ?></td>
            <td class="small"><?php if ($r['token_hint']): ?><span class="font-monospace">••••<?= e($r['token_hint']) ?></span> <?= status_badge((string) $r['token_status']) ?><div><a href="<?= e(url('pay/return/' . $r['access_key'])) ?>"><?= e(t('Receipt link')) ?></a></div><?php else: ?>—<?php endif; ?></td>
            <td class="text-end"><?php if (\App\Services\PaymentRules::refundable($r)): ?>
                <form method="post" action="<?= e(url('admin/payments/' . (int) $r['id'] . '/refund')) ?>" data-confirm="<?= e($r['upgrade_token_id'] !== null ? t('Refund this upgrade? The money goes back to the buyer and the license returns to its previous plan.') : ($r['renews_token_id'] !== null ? t('Refund this renewal? The money goes back to the buyer and the days it added are removed.') : t('Refund this order? The money goes back to the buyer and the license is revoked.'))) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><?= e(t('Refund')) ?></button></form>
            <?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
<?php endif; ?>
