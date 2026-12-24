<?php /** @var array $mailboxes */
require __DIR__ . '/_tabs.php';
$canManage = auth_user()['role'] === 'owner';
$purposes = ['inbox' => t('Inbox'), 'bounces' => t('Bounce notices'), 'both' => t('Inbox + bounces')];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <p class="text-body-secondary mb-0"><?= e(t('Mailboxes the app reads: your inbox, and bounce notices that tell you which emails failed to deliver.')) ?></p>
    <?php if ($canManage): ?><a class="btn btn-primary" href="<?= e(url('settings/mailboxes/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('Add mailbox')) ?></a><?php endif; ?>
</div>

<?php if (!$mailboxes): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5">
        <i class="bi bi-inbox fs-1"></i>
        <p class="mt-2 mb-0"><?= e(t('No mailbox yet. Add one to receive mail and detect bounced emails.')) ?></p>
    </div></div>
<?php endif; ?>

<?php foreach ($mailboxes as $m): ?>
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between gap-2">
            <div>
                <div class="fw-semibold">
                    <?= e($m['label']) ?>
                    <span class="badge text-bg-secondary"><?= e(strtoupper($m['protocol'])) ?></span>
                    <span class="badge text-bg-light border"><?= e($purposes[$m['purpose']] ?? $m['purpose']) ?></span>
                    <?php if ((int) $m['is_active'] === 0): ?><span class="badge text-bg-warning"><?= e(t('Paused')) ?></span><?php endif; ?>
                </div>
                <div class="small text-body-secondary"><?= e($m['email']) ?> · <?= e($m['host']) ?>:<?= (int) $m['port'] ?> (<?= e($m['encryption']) ?>)</div>
                <div class="small text-body-secondary"><?= e(t('Last sync:')) ?> <?= e(human_date($m['last_sync_at'], user_tz())) ?></div>
                <?php if ($m['last_error']): ?><div class="small text-danger"><?= e(t('Last error:')) ?> <span style="white-space:pre-line"><?= e($m['last_error']) ?></span></div><?php endif; ?>
            </div>
            <?php if ($canManage): ?>
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <form method="post" action="<?= e(url('settings/mailboxes/' . (int) $m['id'] . '/test')) ?>"><?= csrf_field() ?>
                        <button class="btn btn-sm btn-outline-primary"><i class="bi bi-plug"></i> <?= e(t('Test')) ?></button></form>
                    <form method="post" action="<?= e(url('settings/mailboxes/' . (int) $m['id'] . '/toggle')) ?>"><?= csrf_field() ?>
                        <button class="btn btn-sm btn-outline-secondary"><?= e((int) $m['is_active'] === 1 ? t('Pause') : t('Enable')) ?></button></form>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('settings/mailboxes/' . (int) $m['id'] . '/edit')) ?>"><?= e(t('Edit')) ?></a>
                    <form method="post" action="<?= e(url('settings/mailboxes/' . (int) $m['id'] . '/delete')) ?>"
                          data-confirm="<?= e(t('Remove :name? Messages already downloaded from it will be deleted from the app (not from your mail server).', ['name' => $m['label']])) ?>">
                        <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><?= e(t('Delete')) ?></button></form>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
