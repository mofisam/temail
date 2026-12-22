<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-1"><?= e(t('Create your account')) ?></h2>
        <p class="text-body-secondary small"><?= e(t('You need a license token from the vendor. It is tied to this domain:')) ?> <strong><?= e(\App\Services\LicenseService::currentDomain()) ?></strong>.</p>
        <form method="post" action="<?= e(url('register')) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="token"><?= e(t('License token')) ?></label>
                <input class="form-control font-monospace text-uppercase" id="token" name="token" value="<?= old('token') ?>"
                       placeholder="TM-XXXXX-XXXXX-XXXXX-XXXXX" maxlength="60" required autofocus>
            </div>
            <div class="mb-3">
                <label class="form-label" for="name"><?= e(t('Your name')) ?></label>
                <input class="form-control" id="name" name="name" value="<?= old('name') ?>" required maxlength="120" autocomplete="name">
            </div>
            <div class="mb-3">
                <label class="form-label" for="company"><?= e(t('Company name')) ?> <span class="text-body-secondary"><?= e(t('(optional)')) ?></span></label>
                <input class="form-control" id="company" name="company" value="<?= old('company') ?>" maxlength="120" autocomplete="organization">
            </div>
            <div class="mb-3">
                <label class="form-label" for="email"><?= e(t('Email')) ?></label>
                <input class="form-control" id="email" type="email" name="email" value="<?= old('email') ?>" required autocomplete="email">
            </div>
            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label class="form-label" for="password"><?= e(t('Password')) ?></label>
                    <input class="form-control" id="password" type="password" name="password" required autocomplete="new-password">
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="password_confirm"><?= e(t('Confirm')) ?></label>
                    <input class="form-control" id="password_confirm" type="password" name="password_confirm" required autocomplete="new-password">
                </div>
                <div class="form-text mt-0"><?= e(t('At least 8 characters with a letter and a number.')) ?></div>
            </div>
            <button class="btn btn-primary w-100" type="submit"><?= e(t('Activate & create account')) ?></button>
        </form>
    </div>
    <div class="card-footer text-center small">
        <?= e(t('Already registered?')) ?> <a href="<?= e(url('login')) ?>"><?= e(t('Sign in')) ?></a>
    </div>
</div>
