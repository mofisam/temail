<?php /** @var bool $valid @var string $token @var bool $twoStep */ ?>
<div class="card shadow-sm">
    <div class="card-body p-4">
    <?php if (!$valid): ?>
        <h2 class="h5 mb-2"><?= e(t('This link no longer works')) ?></h2>
        <p class="small text-body-secondary"><?= e(t('It has expired or was already used. Links work once, for :minutes minutes.', ['minutes' => (int) \App\Services\ResetRules::TTL_MINUTES])) ?></p>
        <a class="btn btn-primary w-100" href="<?= e(url('forgot-password')) ?>"><?= e(t('Get a new link')) ?></a>
    <?php else: ?>
        <h2 class="h5 mb-2"><?= e(t('Choose a new password')) ?></h2>
        <p class="small text-body-secondary"><?= e(t('At least 8 characters with a letter and a number. You will be signed out on all other devices.')) ?><?= $twoStep ? ' ' . e(t('Two-step sign-in stays on: you will still need your authenticator code.')) : '' ?></p>
        <form method="post" action="<?= e(url('reset-password/' . $token)) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <div class="mb-3"><label class="form-label" for="password"><?= e(t('New password')) ?></label>
                <input class="form-control" id="password" type="password" name="password" required minlength="8" autofocus autocomplete="new-password"></div>
            <div class="mb-3"><label class="form-label" for="password_confirm"><?= e(t('Repeat it')) ?></label>
                <input class="form-control" id="password_confirm" type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></div>
            <button class="btn btn-primary w-100" type="submit"><?= e(t('Change password')) ?></button>
        </form>
    <?php endif; ?>
    </div>
</div>
