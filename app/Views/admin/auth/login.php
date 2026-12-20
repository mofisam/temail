<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-1">Staff sign-in</h2>
        <p class="small text-body-secondary">For the people who run <?= e(app_name()) ?>. Customers sign in on the normal sign-in page.</p>
        <form method="post" action="<?= e(url('admin/login')) ?>">
            <?= csrf_field() ?>
            <div class="mb-3"><label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" type="email" name="email" value="<?= old('email') ?>" required autofocus autocomplete="username"></div>
            <div class="mb-3"><label class="form-label" for="password">Password</label>
                <input class="form-control" id="password" type="password" name="password" required autocomplete="current-password"></div>
            <button class="btn btn-primary w-100" type="submit">Sign in</button>
        </form>
    </div>
</div>
