<?php /** @var array $p @var string $state @var string $message @var ?string $token @var ?array $plan @var string $receiptUrl @var ?array $renewed */ ?>
<?php if ($state === 'paid' && !$token): ?>
    <?php $up = $p['upgrade_token_id'] !== null; ?>
    <h1 class="h4 mb-1"><i class="bi bi-check-circle-fill text-success"></i> <?= $up ? 'Plan upgraded' : 'License renewed' ?></h1>
    <p class="text-body-secondary">Thank you, <?= e($p['buyer_name']) ?>. Your <strong><?= e($plan['name'] ?? '') ?></strong> license <?= $up ? 'is active with the bigger limits now and still ends on' : 'now runs until' ?>
        <strong><?= $renewed && $renewed['expires_at'] ? e(human_date($renewed['expires_at'], user_tz(), 'd M Y')) : 'further notice' ?></strong>.</p>
    <?php if ($p['edition'] === 'selfhosted'): ?>
        <div class="alert alert-info small">Nothing to enter. Your own Temail picks up the new date at its next automatic check (every few hours), or straight away: open <strong>License</strong> there and choose <strong>Check license now</strong>.</div>
    <?php else: ?>
        <div class="alert alert-info small">Nothing to enter. The new date is already active on your account.</div>
    <?php endif; ?>
    <p class="small text-body-secondary">Reference <?= e($p['reference']) ?>.<?php if ((int) $p['discount_minor'] > 0): ?> You saved <?= e(\App\Services\PaymentRules::money((int) $p['discount_minor'], (string) $p['currency'])) ?> with your coupon.<?php endif; ?></p>
    <a class="btn btn-primary" href="<?= e(url($p['edition'] === 'selfhosted' ? 'login' : 'dashboard')) ?>">Continue</a>
<?php elseif ($state === 'attention'): ?>
    <h1 class="h4 mb-1">We received your payment</h1>
    <p class="text-body-secondary"><?= e($message) ?></p>
<?php elseif ($state === 'paid' && $token): ?>
    <h1 class="h4 mb-1"><i class="bi bi-check-circle-fill text-success"></i> Payment received</h1>
    <p class="text-body-secondary">Thank you, <?= e($p['buyer_name']) ?>. Here is your license token for the <strong><?= e($plan['name'] ?? '') ?></strong> plan<?= !empty($p['term_days']) ? ' (' . e(\App\Services\PlanTerms::label((int) $p['term_days'])) . ')' : '' ?>.</p>
    <div class="panel p-3 mb-3">
        <div class="small text-body-secondary mb-1">License token</div>
        <div class="d-flex gap-2 align-items-center">
            <code class="fs-5 flex-grow-1 user-select-all" id="tok"><?= e($token) ?></code>
            <button class="btn btn-outline-secondary btn-sm" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('tok').textContent)">Copy</button>
        </div>
    </div>
    <?php if ($p['edition'] === 'selfhosted'): ?>
        <div class="panel p-3 mb-3">
            <div class="fw-semibold mb-1">Download Temail</div>
            <p class="small text-body-secondary mb-2">One zip file with everything you need to run Temail on your own domain.</p>
            <a class="btn btn-primary" href="<?= e(url('pay/download/' . $p['access_key'])) ?>"><i class="bi bi-download"></i> Download Temail</a>
        </div>
        <ol class="mb-3">
            <li>Unzip the file and upload its contents to your hosting (for example with your host's File Manager).</li>
            <li>Point your domain, or subdomain such as mail.yourdomain.com, to the <code>public</code> folder. If your host will not let you, upload everything to the web root as it is: a <code>.htaccess</code> file inside already forwards visitors to <code>public</code>.</li>
            <li>Create an empty MySQL database and a user for it in your hosting panel.</li>
            <li>Open your domain in a browser. The installer asks for the database details and creates your admin account.</li>
            <li>Sign in, open <strong>License</strong>, paste the token above and choose Activate. It binds to that domain.</li>
        </ol>
        <p class="small text-body-secondary">Needs PHP 8.2 or newer with mysqli, openssl, curl and zip. The full guide, <code>docs/CUSTOMER_INSTALL.md</code>, is inside the zip.</p>
    <?php else: ?>
        <ol class="mb-3"><li>Sign in (or <a href="<?= e(url('register')) ?>">create your account</a>).</li><li>Paste this token when asked, or open <strong>License</strong> to enter it.</li></ol>
    <?php endif; ?>
    <div class="alert alert-info small">Keep this page's address: <span class="user-select-all"><?= e($receiptUrl) ?></span><br>Anyone with the link can see your token, so do not share it. Reference <?= e($p['reference']) ?>.<?php if ((int) $p['discount_minor'] > 0): ?> You saved <?= e(\App\Services\PaymentRules::money((int) $p['discount_minor'], (string) $p['currency'])) ?> with your coupon.<?php endif; ?></div>
    <a class="btn btn-primary" href="<?= e(url($p['edition'] === 'selfhosted' ? 'login' : 'register')) ?>">Continue</a>
<?php elseif ($state === 'pending'): ?>
    <h1 class="h4 mb-1">Confirming your payment</h1>
    <p class="text-body-secondary"><?= e($message ?: 'Paystack is still confirming your payment.') ?> This page checks again in a few seconds.</p>
    <meta http-equiv="refresh" content="6">
    <a class="btn btn-outline-secondary" href="">Check now</a>
<?php else: ?>
    <h1 class="h4 mb-1">Payment not completed</h1>
    <p class="text-body-secondary"><?= e($message ?: 'We did not receive this payment.') ?> You have not been charged for a license. If money left your account, contact us with reference <strong><?= e($p['reference']) ?></strong>.</p>
    <a class="btn btn-primary" href="<?= e(url('buy')) ?>">Try again</a>
<?php endif; ?>
