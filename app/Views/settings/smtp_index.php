<?php /** @var array $accounts @var ?int $limit @var array $me */
require __DIR__ . '/_tabs.php';
$canManage = in_array($me['role'], ['owner', 'super_admin'], true);
$atLimit = $limit !== null && count($accounts) >= $limit;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <p class="text-body-secondary mb-0">
        The servers your campaigns are sent through.
        <?php if ($limit !== null): ?><span class="badge text-bg-light border"><?= count($accounts) ?> / <?= (int) $limit ?> used</span><?php endif; ?>
    </p>
    <?php if ($canManage): ?>
        <a class="btn btn-primary <?= $atLimit ? 'disabled' : '' ?>" href="<?= e(url('settings/smtp/create')) ?>"><i class="bi bi-plus-lg"></i> Add SMTP account</a>
    <?php endif; ?>
</div>

<?php if (!$accounts): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5">
        <i class="bi bi-send fs-1"></i>
        <p class="mt-2 mb-0">No sending account yet. Add one to start sending campaigns.</p>
    </div></div>
<?php endif; ?>

<?php foreach ($accounts as $a): ?>
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <div class="fw-semibold">
                        <?= e($a['label']) ?>
                        <?php if ((int) $a['is_default'] === 1): ?><span class="badge text-bg-primary">Default</span><?php endif; ?>
                        <?php if ((int) $a['is_verified'] === 1): ?><span class="badge text-bg-success">Verified</span>
                        <?php else: ?><span class="badge text-bg-warning">Not verified</span><?php endif; ?>
                    </div>
                    <div class="small text-body-secondary">
                        <?= e($a['from_name']) ?> &lt;<?= e($a['from_email']) ?>&gt; ·
                        <?= e($a['host']) ?>:<?= (int) $a['port'] ?> (<?= e($a['encryption']) ?>) ·
                        <?= number_format((int) $a['daily_limit']) ?>/day, <?= number_format((int) $a['hourly_limit']) ?>/hour
                    </div>
                    <?php if ($a['last_test_at']): ?>
                        <div class="small mt-1 <?= str_starts_with((string) $a['last_test_result'], 'OK') ? 'text-success' : 'text-danger' ?>">
                            Last test <?= e(human_date($a['last_test_at'], user_tz())) ?>: <span style="white-space:pre-line"><?= e($a['last_test_result']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($canManage): ?>
                    <div class="d-flex flex-wrap align-items-start gap-2">
                        <form method="post" action="<?= e(url('settings/smtp/' . (int) $a['id'] . '/test')) ?>" class="input-group input-group-sm" style="max-width:21rem">
                            <?= csrf_field() ?>
                            <input class="form-control" type="email" name="to" placeholder="<?= e(auth_user()['email']) ?>" aria-label="Send test to">
                            <button class="btn btn-outline-primary" type="submit"><i class="bi bi-send-check"></i> Send test</button>
                        </form>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('settings/smtp/' . (int) $a['id'] . '/edit')) ?>">Edit</a>
                        <form method="post" action="<?= e(url('settings/smtp/' . (int) $a['id'] . '/delete')) ?>" data-confirm="Remove <?= e($a['label']) ?>?">
                            <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
