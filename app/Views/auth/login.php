<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3"><?= e(t('Sign in')) ?></h2>
        <form method="post" action="<?= e(url('login')) ?>" autocomplete="on">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="email"><?= e(t('Email')) ?></label>
                <input class="form-control" id="email" type="email" name="email" value="<?= old('email') ?>" required autofocus autocomplete="username">
            </div>
            <div class="mb-3">
                <label class="form-label d-flex justify-content-between" for="password"><?= e(t('Password')) ?> <a class="small fw-normal" href="<?= e(url('forgot-password')) ?>"><?= e(t('Forgot password?')) ?></a></label>
                <input class="form-control" id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <button class="btn btn-primary w-100" type="submit"><?= e(t('Sign in')) ?></button>
        </form>
    </div>
    <?php if (!empty($canRegister)): ?>
        <div class="card-footer text-center small">
            <?= e(t('Have a license token?')) ?> <a href="<?= e(url('register')) ?>"><?= e(t('Create your account')) ?></a><br>
            <?= e(t('No token yet?')) ?> <a href="<?= e(url('buy')) ?>"><?= e(t('Buy TEmailBox')) ?></a>
        </div>
    <?php endif; ?>
</div>
