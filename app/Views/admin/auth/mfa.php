<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-2"><?= e(t('Enter your code')) ?></h2>
        <p class="small text-body-secondary"><?= e(t('Open your authenticator app and type the 6-digit code. Lost your phone? Type one of your recovery codes instead.')) ?></p>
        <form method="post" action="<?= e(url('admin/login/2fa')) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="code"><?= e(t('Code')) ?></label>
                <input class="form-control form-control-lg" id="code" name="code" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="12">
            </div>
            <button class="btn btn-primary w-100" type="submit"><?= e(t('Sign in')) ?></button>
        </form>
    </div>
    <div class="card-footer text-center small"><a href="<?= e(url('admin/login')) ?>"><?= e(t('Start again')) ?></a></div>
</div>
