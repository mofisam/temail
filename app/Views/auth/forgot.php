<?php /** @var bool $sent */ ?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-2"><?= e(t('Forgot your password?')) ?></h2>
    <?php if ($sent): ?>
        <div class="alert alert-success mb-3"><?= e(t('If an account uses that email address, a link to choose a new password is on its way. It works for :minutes minutes.', ['minutes' => (int) \App\Services\ResetRules::TTL_MINUTES])) ?></div>
        <p class="small text-body-secondary mb-0"><?= e(t('Nothing arrived after a few minutes? Check your spam folder, or ask the person who manages your account.')) ?></p>
    <?php else: ?>
        <p class="small text-body-secondary"><?= e(t('Enter the email you sign in with and we will send you a link to choose a new password.')) ?></p>
        <form method="post" action="<?= e(url('forgot-password')) ?>">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="email"><?= e(t('Email')) ?></label>
                <input class="form-control" id="email" type="email" name="email" required autofocus autocomplete="username">
            </div>
            <button class="btn btn-primary w-100" type="submit"><?= e(t('Send the link')) ?></button>
        </form>
    <?php endif; ?>
    </div>
    <div class="card-footer text-center small"><a href="<?= e(url('login')) ?>"><?= e(t('Back to sign in')) ?></a></div>
</div>
