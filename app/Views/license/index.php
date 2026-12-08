<?php
/** @var array $lic @var array $user @var bool $selfHosted @var ?string $lastCheck @var ?string $lastError @var ?string $renewUrl @var ?string $renewToken */
$renewUrl = $renewUrl ?? '';
$renewToken = $renewToken ?? null;
$isMember = $user['owner_id'] !== null;
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="h4 mb-3">License</h1>

        <div class="card mb-4">
            <div class="card-body">
                <?php if ($lic['admin']): ?>
                    <p class="mb-0"><i class="bi bi-shield-fill-check text-success"></i> Super admin accounts do not need a license token.</p>
                <?php elseif ($lic['valid']): ?>
                    <div class="d-flex align-items-center mb-3">
                        <i class="bi bi-shield-fill-check text-success fs-3 me-2"></i>
                        <div>
                            <div class="fw-semibold">License active</div>
                            <div class="small text-body-secondary">Bound to <strong><?= e($lic['domain']) ?></strong></div>
                        </div>
                    </div>
                    <dl class="row mb-0 small">
                        <dt class="col-sm-4">Plan</dt><dd class="col-sm-8"><?= e($lic['plan']['name'] ?? '—') ?></dd>
                        <dt class="col-sm-4">Token</dt><dd class="col-sm-8 font-monospace">••••-<?= e($lic['token']['token_hint'] ?? '') ?></dd>
                        <dt class="col-sm-4">Expires</dt>
                        <dd class="col-sm-8">
                            <?php if ($lic['token']['expires_at'] === null): ?>
                                Never (lifetime)
                            <?php else: ?>
                                <?= e(human_date($lic['token']['expires_at'], user_tz(), 'd M Y')) ?>
                                (<?= (int) $lic['days_left'] ?> day<?= (int) $lic['days_left'] === 1 ? '' : 's' ?> left)
                            <?php endif; ?>
                        </dd>
                    </dl>
                <?php else: ?>
                    <div class="d-flex align-items-center">
                        <i class="bi bi-shield-fill-x text-danger fs-3 me-2"></i>
                        <div>
                            <div class="fw-semibold">License not valid</div>
                            <div class="small text-body-secondary"><?= e($lic['reason']) ?></div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <?php
            $expiring = !$lic['admin'] && !$isMember && $renewUrl !== '' && ($lic['token'] !== null && ($lic['token']['expires_at'] ?? null) !== null || (!$lic['valid'] && $lic['token'] !== null));
            $soon = $lic['valid'] && $lic['days_left'] !== null && $lic['days_left'] <= 30;
            if ($expiring): ?>
            <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2 <?= (!$lic['valid'] || $soon) ? 'bg-warning-subtle' : '' ?>">
                <span class="small"><?= !$lic['valid'] ? 'Your license has run out. Renew to keep sending.' : ($soon ? 'Your license ends soon. Renew now and no days are lost.' : 'You can renew any time. The days are added after your current end date.') ?></span>
                <?php if ($selfHosted): ?>
                    <form method="post" action="<?= e($renewUrl) ?>" target="_blank" rel="noopener"><input type="hidden" name="token" value="<?= e((string) $renewToken) ?>"><button class="btn <?= (!$lic['valid'] || $soon) ? 'btn-primary' : 'btn-outline-primary' ?>">Renew on <?= e((string) parse_url($renewUrl, PHP_URL_HOST)) ?></button></form>
                <?php else: ?>
                    <span class="d-flex gap-2"><?php if ($lic['valid']): ?><a class="btn btn-outline-secondary" href="<?= e(url('license/upgrade')) ?>">Upgrade plan</a><?php endif; ?>
                    <a class="btn <?= (!$lic['valid'] || $soon) ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e($renewUrl) ?>">Renew license</a></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($selfHosted): ?>
            <div class="card mb-4"><div class="card-body small">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        Last confirmed with the vendor: <strong><?= $lastCheck ? e(human_date($lastCheck, user_tz())) : 'never' ?></strong>.
                        <span class="text-body-secondary">This copy re-checks automatically every few hours.</span>
                        <?php if ($lastError): ?><div class="text-danger mt-1"><?= e($lastError) ?></div><?php endif; ?>
                    </div>
                    <?php if (!$isMember): ?>
                    <div class="d-flex gap-2">
                        <form method="post" action="<?= e(url('license/check')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary">Check license now</button></form>
                        <form method="post" action="<?= e(url('license/release')) ?>" data-confirm="Release this license? This copy stops working until you enter a token again."><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary">Release license</button></form>
                    </div>
                    <?php endif; ?>
                </div>
            </div></div>
        <?php endif; ?>

        <?php if (!$lic['admin']): ?>
            <div class="card">
                <div class="card-header"><?= $lic['valid'] ? 'Renew or replace license' : 'Enter a license token' ?></div>
                <div class="card-body">
                    <?php if ($isMember): ?>
                        <p class="mb-0 text-body-secondary">Your access follows the account owner's license. Ask the owner to enter a token.</p>
                    <?php else: ?>
                        <form method="post" action="<?= e(url('license/activate')) ?>" autocomplete="off">
                            <?= csrf_field() ?>
                            <label class="form-label" for="token">Token</label>
                            <div class="input-group">
                                <input class="form-control font-monospace text-uppercase" id="token" name="token" value="<?= old('token') ?>"
                                       placeholder="TM-XXXXX-XXXXX-XXXXX-XXXXX" maxlength="60" required>
                                <button class="btn btn-primary" type="submit">Activate</button>
                            </div>
                            <div class="form-text">The token will be bound to <strong><?= e($lic['domain'] ?: 'this domain') ?></strong>.</div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
