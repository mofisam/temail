<?php /** @var string $tab */
$__me = auth_user();
$__isOwner = $__me && ($__me['owner_id'] ?? null) === null;
$__tabs = ['profile' => ['Profile', 'settings'], 'security' => ['Security', 'settings/security']];
if ($__isOwner) { // team members only have their own profile here; the rest is the account owner's
    $__tabs += ['smtp' => ['Sending (SMTP)', 'settings/smtp'], 'mailboxes' => ['Receiving (mailboxes)', 'settings/mailboxes']];
    if (($__me['role'] ?? '') === 'owner') { $__tabs['team'] = ['Team', 'settings/team']; }
    $__tabs += ['api' => ['API', 'settings/api'], 'webhooks' => ['Webhooks', 'settings/webhooks'], 'deliverability' => ['Deliverability', 'settings/deliverability'], 'backup' => ['Backup', 'settings/backup'], 'health' => ['Setup check', 'settings/health'], 'updates' => ['Updates', 'settings/updates']];
}
?>
<h1 class="h4 mb-3">Settings</h1>
<nav class="subnav" aria-label="Settings">
    <?php foreach ($__tabs as $key => [$label, $path]): ?>
        <a class="<?= $tab === $key ? 'active' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> href="<?= e(url($path)) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
