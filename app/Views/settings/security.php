<?php /** @var bool $on @var int $left @var string $secret @var string $uri @var ?array $codes @var array $events */
require __DIR__ . '/_tabs.php'; ?>
<div class="row g-4">
<div class="col-lg-7">
<?php if ($codes): ?>
    <div class="card border-warning mb-3"><div class="card-header"><?= e(t('Save your recovery codes')) ?></div><div class="card-body">
        <p><?= th('If you lose your phone, each of these codes lets you sign in once. They are shown :only. Store them somewhere safe, such as a password manager.', ['only' => '<strong>' . e(t('only now')) . '</strong>']) ?></p>
        <pre class="user-select-all fs-6 mb-0"><?php foreach ($codes as $c): ?><?= e($c) ?>
<?php endforeach; ?></pre>
</div></div>
<?php endif; ?>
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center"><?= e(t('Two-step sign-in')) ?> <?= $on ? '<span class="badge text-bg-success">' . e(t('On')) . '</span>' : '<span class="badge text-bg-secondary">' . e(t('Off')) . '</span>' ?></div>
    <div class="card-body">
    <?php if ($on): ?>
        <p><?= e(t('Signing in needs your password and a 6-digit code from your authenticator app. :n recovery code(s) left.', ['n' => (int) $left])) ?></p>
        <form method="post" action="<?= e(url('settings/security/disable')) ?>" data-confirm="<?= e(t('Turn off two-step sign-in?')) ?>">
            <?= csrf_field() ?>
            <div class="row g-2">
                <div class="col-sm-6"><label class="form-label" for="pw"><?= e(t('Password')) ?></label><input class="form-control" id="pw" type="password" name="password" required autocomplete="current-password"></div>
                <div class="col-sm-6"><label class="form-label" for="cd"><?= e(t('Code or recovery code')) ?></label><input class="form-control" id="cd" name="code" required autocomplete="one-time-code"></div>
            </div>
            <button class="btn btn-outline-danger mt-3"><?= e(t('Turn off')) ?></button>
        </form>
    <?php elseif ($secret === ''): ?>
        <p><?= e(t('Add a second step to your sign-in. Even if someone learns your password, they cannot get in without your phone.')) ?></p>
        <form method="post" action="<?= e(url('settings/security/start')) ?>"><?= csrf_field() ?><button class="btn btn-primary"><?= e(t('Set up two-step sign-in')) ?></button></form>
    <?php else: ?>
        <?php try { $qr = \App\Services\QrCode::svg($uri, 200, 'M', t('QR code to add TEmailBox to your authenticator app')); } catch (\Throwable $e) { $qr = ''; } ?>
        <ol class="mb-3">
            <li class="mb-3"><?= e(t('Open an authenticator app (Google Authenticator, Authy, 1Password, Microsoft Authenticator) and')) ?>
                <?= e($qr !== '' ? t('scan this code with its camera:') : t('add an account with the key below:')) ?>
                <?php if ($qr !== ''): ?>
                    <div class="my-2 d-inline-block border rounded p-1 bg-white" style="line-height:0"><?= $qr /* generated here from the secret; contains no user text */ ?></div>
                    <div class="small text-body-secondary"><?= e(t('The code is drawn on this page and never sent to another website.')) ?></div>
                    <details class="small mt-2"><summary><?= e(t('Cannot scan? Type the key instead')) ?></summary>
                        <code class="user-select-all fs-6"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code><br>
                        <a href="<?= e($uri) ?>"><?= e(t('Open in my authenticator app')) ?></a> <?= e(t('(on this phone)')) ?>
                    </details>
                <?php else: ?>
                    <br><code class="user-select-all fs-6"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code><br>
                    <a class="small" href="<?= e($uri) ?>"><?= e(t('Open in my authenticator app')) ?></a>
                <?php endif; ?></li>
            <li><?= e(t('Type the 6-digit code it shows.')) ?></li>
        </ol>
        <form method="post" action="<?= e(url('settings/security/enable')) ?>" class="d-flex gap-2">
            <?= csrf_field() ?>
            <input class="form-control" style="max-width:10rem" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus autocomplete="one-time-code" aria-label="<?= e(t('6-digit code')) ?>">
            <button class="btn btn-primary"><?= e(t('Turn on')) ?></button>
        </form>
    <?php endif; ?>
    </div>
</div>
</div><div class="col-lg-5">
    <div class="card mb-3">
        <div class="card-header"><?= e(t('Signed in somewhere you don\'t use?')) ?></div>
        <div class="card-body small">
            <p><?= e(t('Sign out of every other browser and device, such as a shared computer or a lost phone. This browser stays signed in. Changing your password does this automatically.')) ?></p>
            <form method="post" action="<?= e(url('settings/security/signout-others')) ?>" data-confirm="<?= e(t('Sign out of all other devices?')) ?>"><?= csrf_field() ?><button class="btn btn-outline-danger btn-sm"><?= e(t('Sign out everywhere else')) ?></button></form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><?= e(t('Recent sign-ins and changes')) ?></div>
        <?php if (!$events): ?>
            <div class="card-body small text-body-secondary mb-0"><?= e(t('Nothing recorded yet.')) ?></div>
        <?php else: $tz = user_tz(); ?>
            <ul class="list-group list-group-flush small">
            <?php foreach ($events as $ev): [$txt, $col] = \App\Services\SecurityEvents::describe((string) $ev['action']); ?>
                <li class="list-group-item d-flex justify-content-between gap-2">
                    <span><span class="badge text-bg-<?= e($col) ?> me-1">&nbsp;</span><?= e(t($txt)) ?><br><span class="text-body-secondary"><?= e((string) $ev['ip_address']) ?></span></span>
                    <span class="text-body-secondary text-end"><?= e(human_date($ev['created_at'], $tz)) ?></span>
                </li>
            <?php endforeach; ?>
            </ul>
            <div class="card-footer small text-body-secondary"><?= e(t('Don\'t recognise something? Change your password and turn on two-step sign-in.')) ?></div>
        <?php endif; ?>
    </div>
</div>
</div>
