<?php /** @var array $p @var string $state @var string $message @var ?string $token @var ?array $plan @var string $receiptUrl @var ?array $renewed */ ?>
<?php if ($state === 'paid' && !$token): ?>
    <?php $up = $p['upgrade_token_id'] !== null; ?>
    <h1 class="h4 mb-1"><i class="bi bi-check-circle-fill text-success"></i> <?= e($up ? t('Plan upgraded') : t('License renewed')) ?></h1>
    <p class="text-body-secondary"><?= th($up ? 'Thank you, :name. Your :plan license is active with the bigger limits now and still ends on :date.' : 'Thank you, :name. Your :plan license now runs until :date.', ['name' => e($p['buyer_name']), 'plan' => '<strong>' . e($plan['name'] ?? '') . '</strong>', 'date' => '<strong>' . ($renewed && $renewed['expires_at'] ? e(human_date($renewed['expires_at'], user_tz(), 'd M Y')) : e(t('further notice'))) . '</strong>']) ?></p>
    <?php if ($p['edition'] === 'selfhosted'): ?>
        <div class="alert alert-info small"><?= th('Nothing to enter. Your own TEmailBox picks up the new date at its next automatic check (every few hours), or straight away: open :license there and choose :check.', ['license' => '<strong>' . e(t('License')) . '</strong>', 'check' => '<strong>' . e(t('Check license now')) . '</strong>']) ?></div>
    <?php else: ?>
        <div class="alert alert-info small"><?= e(t('Nothing to enter. The new date is already active on your account.')) ?></div>
    <?php endif; ?>
    <p class="small text-body-secondary"><?= e(t('Reference :ref.', ['ref' => $p['reference']])) ?><?php if ((int) $p['discount_minor'] > 0): ?> <?= e(t('You saved :amount with your coupon.', ['amount' => \App\Services\PaymentRules::money((int) $p['discount_minor'], (string) $p['currency'])])) ?><?php endif; ?></p>
    <a class="btn btn-primary" href="<?= e(url($p['edition'] === 'selfhosted' ? 'login' : 'dashboard')) ?>"><?= e(t('Continue')) ?></a>
<?php elseif ($state === 'attention'): ?>
    <h1 class="h4 mb-1"><?= e(t('We received your payment')) ?></h1>
    <p class="text-body-secondary"><?= e($message) ?></p>
<?php elseif ($state === 'paid' && $token): ?>
    <h1 class="h4 mb-1"><i class="bi bi-check-circle-fill text-success"></i> <?= e(t('Payment received')) ?></h1>
    <p class="text-body-secondary"><?= th('Thank you, :name. Here is your license token for the :plan plan:term.', ['name' => e($p['buyer_name']), 'plan' => '<strong>' . e($plan['name'] ?? '') . '</strong>', 'term' => !empty($p['term_days']) ? ' (' . e(\App\Services\PlanTerms::label((int) $p['term_days'])) . ')' : '']) ?></p>
    <div class="panel p-3 mb-3">
        <div class="small text-body-secondary mb-1"><?= e(t('License token')) ?></div>
        <div class="d-flex gap-2 align-items-center">
            <code class="fs-5 flex-grow-1 user-select-all" id="tok"><?= e($token) ?></code>
            <button class="btn btn-outline-secondary btn-sm" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('tok').textContent)"><?= e(t('Copy')) ?></button>
        </div>
    </div>
    <?php if ($p['edition'] === 'selfhosted'): ?>
        <div class="panel p-3 mb-3">
            <div class="fw-semibold mb-1"><?= e(t('Download TEmailBox')) ?></div>
            <p class="small text-body-secondary mb-2"><?= e(t('One zip file with everything you need to run TEmailBox on your own domain.')) ?></p>
            <a class="btn btn-primary" href="<?= e(url('pay/download/' . $p['access_key'])) ?>"><i class="bi bi-download"></i> <?= e(t('Download TEmailBox')) ?></a>
        </div>
        <ol class="mb-3">
            <li><?= e(t('Unzip the file and upload its contents to your hosting (for example with your host\'s File Manager).')) ?></li>
            <li><?= th('Point your domain, or subdomain such as mail.yourdomain.com, to the :public folder. If your host will not let you, upload everything to the web root as it is: a :htaccess file inside already forwards visitors to :public.', ['public' => '<code>public</code>', 'htaccess' => '<code>.htaccess</code>']) ?></li>
            <li><?= e(t('Create an empty MySQL database and a user for it in your hosting panel.')) ?></li>
            <li><?= e(t('Open your domain in a browser. The installer asks for the database details and creates your admin account.')) ?></li>
            <li><?= th('Sign in, open :license, paste the token above and choose Activate. It binds to that domain.', ['license' => '<strong>' . e(t('License')) . '</strong>']) ?></li>
        </ol>
        <p class="small text-body-secondary"><?= th('Needs PHP 8.2 or newer with mysqli, openssl, curl and zip. The full guide, :file, is inside the zip.', ['file' => '<code>docs/CUSTOMER_INSTALL.md</code>']) ?></p>
    <?php else: ?>
        <ol class="mb-3"><li><?= th('Sign in (or :link).', ['link' => '<a href="' . e(url('register')) . '">' . e(t('create your account')) . '</a>']) ?></li><li><?= th('Paste this token when asked, or open :license to enter it.', ['license' => '<strong>' . e(t('License')) . '</strong>']) ?></li></ol>
    <?php endif; ?>
    <div class="alert alert-info small"><?= e(t('Keep this page\'s address:')) ?> <span class="user-select-all"><?= e($receiptUrl) ?></span><br><?= e(t('Anyone with the link can see your token, so do not share it. Reference :ref.', ['ref' => $p['reference']])) ?><?php if ((int) $p['discount_minor'] > 0): ?> <?= e(t('You saved :amount with your coupon.', ['amount' => \App\Services\PaymentRules::money((int) $p['discount_minor'], (string) $p['currency'])])) ?><?php endif; ?></div>
    <a class="btn btn-primary" href="<?= e(url($p['edition'] === 'selfhosted' ? 'login' : 'register')) ?>"><?= e(t('Continue')) ?></a>
<?php elseif ($state === 'pending'): ?>
    <h1 class="h4 mb-1"><?= e(t('Confirming your payment')) ?></h1>
    <p class="text-body-secondary"><?= e($message ?: t('Paystack is still confirming your payment.')) ?> <?= e(t('This page checks again in a few seconds.')) ?></p>
    <meta http-equiv="refresh" content="6">
    <a class="btn btn-outline-secondary" href=""><?= e(t('Check now')) ?></a>
<?php else: ?>
    <h1 class="h4 mb-1"><?= e(t('Payment not completed')) ?></h1>
    <p class="text-body-secondary"><?= e($message ?: t('We did not receive this payment.')) ?> <?= th('You have not been charged for a license. If money left your account, contact us with reference :ref.', ['ref' => '<strong>' . e($p['reference']) . '</strong>']) ?></p>
    <a class="btn btn-primary" href="<?= e(url('buy')) ?>"><?= e(t('Try again')) ?></a>
<?php endif; ?>
