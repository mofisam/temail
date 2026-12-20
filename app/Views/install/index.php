<?php /** @var array $checks @var string $host @var bool $selfHosted */
$blocked = false;
foreach ($checks as $c) { if (!$c['ok'] && $c['required']) { $blocked = true; } }
?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Install</h2>

        <ul class="list-unstyled small mb-4">
            <?php foreach ($checks as $c): ?>
                <li>
                    <?php if ($c['ok']): ?><i class="bi bi-check-circle-fill text-success"></i>
                    <?php elseif ($c['required']): ?><i class="bi bi-x-circle-fill text-danger"></i>
                    <?php else: ?><i class="bi bi-exclamation-circle-fill text-warning"></i><?php endif; ?>
                    <?= e($c['label']) ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <form method="post" action="<?= e(url('install')) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <h3 class="h6">Database (use an empty database)</h3>
            <div class="row g-2 mb-3">
                <div class="col-8"><label class="form-label small mb-0">Host</label>
                    <input class="form-control" name="db_host" value="<?= old('db_host', 'localhost') ?>" required></div>
                <div class="col-4"><label class="form-label small mb-0">Port</label>
                    <input class="form-control" name="db_port" value="<?= old('db_port', '3306') ?>" required></div>
                <div class="col-12"><label class="form-label small mb-0">Database name</label>
                    <input class="form-control" name="db_name" value="<?= old('db_name') ?>" required></div>
                <div class="col-6"><label class="form-label small mb-0">User</label>
                    <input class="form-control" name="db_user" value="<?= old('db_user') ?>" required></div>
                <div class="col-6"><label class="form-label small mb-0">Password</label>
                    <input class="form-control" type="password" name="db_pass" autocomplete="new-password"></div>
            </div>

            <h3 class="h6"><?= $selfHosted ? 'Your account (the owner)' : 'Founder (you, the vendor)' ?></h3>
            <div class="row g-2 mb-3">
                <div class="col-12"><label class="form-label small mb-0">Name</label>
                    <input class="form-control" name="admin_name" value="<?= old('admin_name') ?>" required></div>
                <?php if ($selfHosted): ?>
                <div class="col-12"><label class="form-label small mb-0">Company name <span class="text-body-secondary">(optional)</span></label>
                    <input class="form-control" name="admin_company" value="<?= old('admin_company') ?>" maxlength="120"></div>
                <div class="col-12 small text-body-secondary">Your name, email and company are shared with the vendor together with your license, so they know who runs this copy and can support you.</div>
                <?php endif; ?>
                <div class="col-12"><label class="form-label small mb-0">Email</label>
                    <input class="form-control" type="email" name="admin_email" value="<?= old('admin_email') ?>" required></div>
                <div class="col-12"><label class="form-label small mb-0">Password</label>
                    <input class="form-control" type="password" name="admin_pass" required autocomplete="new-password">
                    <div class="form-text">At least 8 characters with a letter and a number.</div></div>
                <div class="col-12"><label class="form-label small mb-0">Timezone</label>
                    <input class="form-control" name="timezone" value="<?= old('timezone', 'Africa/Lagos') ?>" required></div>
            </div>

            <button class="btn btn-primary w-100" type="submit" <?= $blocked ? 'disabled' : '' ?>>Install</button>
        </form>
    </div>
    <div class="card-footer small text-body-secondary">
        Domain detected: <strong><?= e($host ?: 'unknown') ?></strong>. Run the installer right after uploading; it disables itself when finished.
    </div>
</div>
