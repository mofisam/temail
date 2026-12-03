<?php /** @var array $p @var string $state @var string $message @var ?string $token @var ?array $plan @var string $receiptUrl */ ?>
<?php if ($state === 'paid' && $token): ?>
    <h1 class="h4 mb-1"><i class="bi bi-check-circle-fill text-success"></i> Payment received</h1>
    <p class="text-body-secondary">Thank you, <?= e($p['buyer_name']) ?>. Here is your license token for the <strong><?= e($plan['name'] ?? '') ?></strong> plan.</p>
    <div class="panel p-3 mb-3">
        <div class="small text-body-secondary mb-1">License token</div>
        <div class="d-flex gap-2 align-items-center">
            <code class="fs-5 flex-grow-1 user-select-all" id="tok"><?= e($token) ?></code>
            <button class="btn btn-outline-secondary btn-sm" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('tok').textContent)">Copy</button>
        </div>
    </div>
    <?php if ($p['edition'] === 'selfhosted'): ?>
        <ol class="mb-3"><li>Install Temail on your domain (the install guide comes with your download).</li><li>Sign in, open <strong>License</strong>, paste this token and choose Activate. It binds to that domain.</li></ol>
    <?php else: ?>
        <ol class="mb-3"><li>Sign in (or <a href="<?= e(url('register')) ?>">create your account</a>).</li><li>Paste this token when asked, or open <strong>License</strong> to enter it.</li></ol>
    <?php endif; ?>
    <div class="alert alert-info small">Keep this page's address: <span class="user-select-all"><?= e($receiptUrl) ?></span><br>Anyone with the link can see your token, so do not share it. Reference <?= e($p['reference']) ?>.</div>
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
