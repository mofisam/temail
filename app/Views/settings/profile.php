<?php /** @var array $user @var string[] $zones */
require __DIR__ . '/_tabs.php'; ?>
<div class="row g-4">
    <div class="col-lg-6">
        <form class="card" method="post" action="<?= e(url('settings/profile')) ?>">
            <?= csrf_field() ?>
            <div class="card-header">Profile</div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="name">Name</label>
                    <input class="form-control" id="name" name="name" value="<?= e($user['name']) ?>" required maxlength="120">
                </div>
                <?php if ($user['owner_id'] === null): ?>
                <div class="mb-3">
                    <label class="form-label" for="company">Company name</label>
                    <input class="form-control" id="company" name="company" value="<?= e($user['company'] ?? '') ?>" maxlength="120" autocomplete="organization">
                    <div class="form-text">Shown to your team and on your receipts.</div>
                </div>
                <?php endif; ?>
                <div class="mb-3">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" id="email" value="<?= e($user['email']) ?>" disabled>
                </div>
                <div class="mb-0">
                    <label class="form-label" for="timezone">Timezone</label>
                    <select class="form-select" id="timezone" name="timezone">
                        <?php foreach ($zones as $z): ?>
                            <option <?= $z === $user['timezone'] ? 'selected' : '' ?>><?= e($z) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Scheduled send times are entered and shown in this timezone.</div>
                </div>
            </div>
            <div class="card-footer"><button class="btn btn-primary">Save profile</button></div>
        </form>
    </div>
    <div class="col-lg-6">
        <form class="card" method="post" action="<?= e(url('settings/password')) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <div class="card-header">Change password</div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="current_password">Current password</label>
                    <input class="form-control" id="current_password" type="password" name="current_password" required autocomplete="current-password">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="new_password">New password</label>
                    <input class="form-control" id="new_password" type="password" name="new_password" required autocomplete="new-password">
                    <div class="form-text">At least 8 characters with a letter and a number.</div>
                </div>
                <div class="mb-0">
                    <label class="form-label" for="new_password_confirm">Confirm new password</label>
                    <input class="form-control" id="new_password_confirm" type="password" name="new_password_confirm" required autocomplete="new-password">
                </div>
            </div>
            <div class="card-footer"><button class="btn btn-primary">Change password</button></div>
        </form>
    </div>
</div>
