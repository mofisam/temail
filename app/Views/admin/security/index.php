<?php /** @var array $s @var bool $on @var int $left @var string $secret @var string $uri @var ?array $codes */ ?>
<div class="row g-4">
<div class="col-lg-7">
<?php if ($codes): ?>
    <div class="card border-warning mb-3"><div class="card-header"><?= e(t('Save your recovery codes')) ?></div><div class="card-body">
        <p><?= th('If you lose your phone, each code lets you sign in once. They are shown :only. Keep them in a password manager.', ['only' => '<strong>' . e(t('only now')) . '</strong>']) ?></p>
        <pre class="user-select-all fs-6 mb-0"><?php foreach ($codes as $c): ?><?= e($c) ?>
<?php endforeach; ?></pre></div></div>
<?php endif; ?>
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center"><?= e(t('Two-step sign-in')) ?> <?= $on ? '<span class="badge text-bg-success">' . e(t('On')) . '</span>' : '<span class="badge text-bg-danger">' . e(t('Required')) . '</span>' ?></div>
    <div class="card-body">
    <?php if ($on): ?>
        <p class="mb-0"><?= e(t('Signing in needs your password and a 6-digit code.')) ?> <?= e(t(':n recovery code(s) left.', ['n' => (int) $left])) ?> <?= e(t('Staff cannot turn this off. If you lose your phone and codes, a Founder can reset it.')) ?></p>
    <?php elseif ($secret === ''): ?>
        <p><?= e(t('Staff accounts must use two-step sign-in. Until it is on, you cannot open any other page.')) ?></p>
        <form method="post" action="<?= e(url('admin/security/2fa/start')) ?>"><?= csrf_field() ?><button class="btn btn-primary"><?= e(t('Set up two-step sign-in')) ?></button></form>
    <?php else: ?>
        <?php try { $qr = \App\Services\QrCode::svg($uri, 200, 'M', t('QR code to add :app staff sign-in to your authenticator app', ['app' => app_name()])); } catch (\Throwable $e) { $qr = ''; } ?>
        <ol class="mb-3">
            <li class="mb-3"><?= e($qr !== '' ? t('Open your authenticator app and scan this code:') : t('Open your authenticator app and add an account with this key:')) ?>
                <?php if ($qr !== ''): ?><div class="my-2 d-inline-block border rounded p-1 bg-white" style="line-height:0"><?= $qr ?></div>
                    <details class="small mt-2"><summary><?= e(t('Cannot scan? Type the key instead')) ?></summary><code class="user-select-all fs-6"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code></details>
                <?php else: ?><br><code class="user-select-all fs-6"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code><?php endif; ?></li>
            <li><?= e(t('Type the 6-digit code it shows.')) ?></li>
        </ol>
        <form method="post" action="<?= e(url('admin/security/2fa/enable')) ?>" class="d-flex gap-2"><?= csrf_field() ?>
            <input class="form-control" style="max-width:10rem" name="code" inputmode="numeric" maxlength="7" required autofocus autocomplete="one-time-code" aria-label="<?= e(t('6-digit code')) ?>">
            <button class="btn btn-primary"><?= e(t('Turn on')) ?></button></form>
    <?php endif; ?>
    </div>
</div>
</div>
<div class="col-lg-5">
    <div class="card mb-3"><div class="card-header"><?= e(t('Change password')) ?></div>
        <form class="card-body" method="post" action="<?= e(url('admin/security/password')) ?>"><?= csrf_field() ?>
            <?php if ((int) $s['must_change_password'] === 1): ?><div class="alert alert-warning py-2 small"><?= e(t('Your password was set by a Founder. Choose your own now.')) ?></div><?php endif; ?>
            <div class="mb-2"><label class="form-label" for="cp"><?= e(t('Current password')) ?></label><input class="form-control" id="cp" type="password" name="current_password" required autocomplete="current-password"></div>
            <div class="mb-2"><label class="form-label" for="np"><?= e(t('New password')) ?></label><input class="form-control" id="np" type="password" name="new_password" required minlength="12" autocomplete="new-password"><div class="form-text"><?= e(t('At least 12 characters, with a letter and a number.')) ?></div></div>
            <div class="mb-3"><label class="form-label" for="np2"><?= e(t('Repeat new password')) ?></label><input class="form-control" id="np2" type="password" name="confirm_password" required autocomplete="new-password"></div>
            <button class="btn btn-primary"><?= e(t('Change password')) ?></button></form></div>
    <div class="card"><div class="card-header"><?= e(t('Sign out everywhere')) ?></div><div class="card-body small">
        <p><?= e(t('Use this if a device is lost or shared.')) ?></p>
        <form method="post" action="<?= e(url('admin/security/signout-others')) ?>" data-confirm="<?= e(t('Sign out of every device?')) ?>"><?= csrf_field() ?><button class="btn btn-outline-danger btn-sm"><?= e(t('Sign out everywhere')) ?></button></form></div></div>
</div>
</div>
