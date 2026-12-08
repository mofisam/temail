<?php /** @var bool $sent */ ?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-2">Forgot your password?</h2>
    <?php if ($sent): ?>
        <div class="alert alert-success mb-3">If an account uses that email address, a link to choose a new password is on its way. It works for <?= (int) \App\Services\ResetRules::TTL_MINUTES ?> minutes.</div>
        <p class="small text-body-secondary mb-0">Nothing arrived after a few minutes? Check your spam folder, or ask the person who manages your account.</p>
    <?php else: ?>
        <p class="small text-body-secondary">Enter the email you sign in with and we will send you a link to choose a new password.</p>
        <form method="post" action="<?= e(url('forgot-password')) ?>">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" type="email" name="email" required autofocus autocomplete="username">
            </div>
            <button class="btn btn-primary w-100" type="submit">Send the link</button>
        </form>
    <?php endif; ?>
    </div>
    <div class="card-footer text-center small"><a href="<?= e(url('login')) ?>">Back to sign in</a></div>
</div>
