<?php /** @var string $tab */
$__me = auth_user();
$__isOwner = $__me && ($__me['owner_id'] ?? null) === null;
$__tabs = ['profile' => [t('Profile'), 'settings'], 'security' => [t('Security'), 'settings/security']];
if ($__isOwner) { // team members only have their own profile here; the rest is the account owner's
    $__tabs += ['smtp' => [t('Sending (SMTP)'), 'settings/smtp'], 'mailboxes' => [t('Receiving (mailboxes)'), 'settings/mailboxes']];
    if (($__me['role'] ?? '') === 'owner') { $__tabs['team'] = [t('Team'), 'settings/team']; }
    $__tabs += ['api' => [t('API'), 'settings/api'], 'webhooks' => [t('Webhooks'), 'settings/webhooks'], 'deliverability' => [t('Deliverability'), 'settings/deliverability'], 'backup' => [t('Backup'), 'settings/backup'], 'health' => [t('Setup check'), 'settings/health'], 'updates' => [t('Updates'), 'settings/updates']];
}
?>
<h1 class="h4 mb-3"><?= e(t('Settings')) ?></h1>
<nav class="subnav" aria-label="<?= e(t('Settings')) ?>">
    <?php foreach ($__tabs as $key => [$label, $path]): ?>
        <a class="<?= $tab === $key ? 'active' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> href="<?= e(url($path)) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
