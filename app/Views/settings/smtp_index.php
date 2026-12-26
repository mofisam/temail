<?php /** @var array $accounts @var ?int $limit @var array $me */
require __DIR__ . '/_tabs.php';
$canManage = $me['role'] === 'owner';
$atLimit = $limit !== null && count($accounts) >= $limit;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <p class="text-body-secondary mb-0">
        <?= e(t('The servers your campaigns are sent through.')) ?>
        <?php if ($limit !== null): ?><span class="badge text-bg-light border"><?= e(t(':n / :max used', ['n' => count($accounts), 'max' => (int) $limit])) ?></span><?php endif; ?>
    </p>
    <?php if ($canManage): ?>
        <a class="btn btn-primary <?= $atLimit ? 'disabled' : '' ?>" href="<?= e(url('settings/smtp/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('Add SMTP account')) ?></a>
    <?php endif; ?>
</div>

<?php if (!$accounts): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5">
        <i class="bi bi-send fs-1"></i>
        <p class="mt-2 mb-0"><?= e(t('No sending account yet. Add one to start sending campaigns.')) ?></p>
    </div></div>
<?php endif; ?>

<?php foreach ($accounts as $a): ?>
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <div class="fw-semibold">
                        <?= e($a['label']) ?>
                        <?php if ((int) $a['is_default'] === 1): ?><span class="badge text-bg-primary"><?= e(t('Default')) ?></span><?php endif; ?>
                        <?php if ((int) $a['is_verified'] === 1): ?><span class="badge text-bg-success"><?= e(t('Verified')) ?></span>
                        <?php else: ?><span class="badge text-bg-warning"><?= e(t('Not verified')) ?></span><?php endif; ?>
                    </div>
                    <div class="small text-body-secondary">
                        <?= e($a['from_name']) ?> &lt;<?= e($a['from_email']) ?>&gt; ·
                        <?= e($a['host']) ?>:<?= (int) $a['port'] ?> (<?= e($a['encryption']) ?>) ·
                        <?= e(t(':day/day, :hour/hour', ['day' => number_format((int) $a['daily_limit']), 'hour' => number_format((int) $a['hourly_limit'])])) ?>
                    </div>
                    <?php if (!empty($a['warmup_started_at']) && ($wl = \App\Services\DeliveryGuard::limits((int) $a['daily_limit'], (int) $a['hourly_limit'], $a['warmup_started_at'], time()))['active']): ?>
                        <div class="small text-warning-emphasis"><?= e(t('Warming up: today up to :n emails.', ['n' => number_format($wl['daily'])])) ?></div>
                    <?php endif; ?>
                    <?php if ($a['last_test_at']): ?>
                        <div class="small mt-1 <?= str_starts_with((string) $a['last_test_result'], 'OK') ? 'text-success' : 'text-danger' ?>">
                            <?= e(t('Last test :date:', ['date' => human_date($a['last_test_at'], user_tz())])) ?> <span style="white-space:pre-line"><?= e($a['last_test_result']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($canManage): ?>
                    <div class="d-flex flex-wrap align-items-start gap-2">
                        <form method="post" action="<?= e(url('settings/smtp/' . (int) $a['id'] . '/test')) ?>" class="input-group input-group-sm" style="max-width:21rem">
                            <?= csrf_field() ?>
                            <input class="form-control" type="email" name="to" placeholder="<?= e(auth_user()['email']) ?>" aria-label="<?= e(t('Send test to')) ?>">
                            <button class="btn btn-outline-primary" type="submit"><i class="bi bi-send-check"></i> <?= e(t('Send test')) ?></button>
                        </form>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('settings/smtp/' . (int) $a['id'] . '/edit')) ?>"><?= e(t('Edit')) ?></a>
                        <form method="post" action="<?= e(url('settings/smtp/' . (int) $a['id'] . '/delete')) ?>" data-confirm="<?= e(t('Remove :name?', ['name' => $a['label']])) ?>">
                            <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><?= e(t('Delete')) ?></button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
