<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Sign in</h2>
        <form method="post" action="<?= e(url('login')) ?>" autocomplete="on">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" type="email" name="email" value="<?= old('email') ?>" required autofocus autocomplete="username">
            </div>
            <div class="mb-3">
                <label class="form-label d-flex justify-content-between" for="password">Password <a class="small fw-normal" href="<?= e(url('forgot-password')) ?>">Forgot password?</a></label>
                <input class="form-control" id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <button class="btn btn-primary w-100" type="submit">Sign in</button>
        </form>
    </div>
    <?php if (!empty($canRegister)): ?>
        <div class="card-footer text-center small">
            Have a license token? <a href="<?= e(url('register')) ?>">Create your account</a><br>
            No token yet? <a href="<?= e(url('buy')) ?>">Buy Temail</a>
        </div>
    <?php endif; ?>
</div>
