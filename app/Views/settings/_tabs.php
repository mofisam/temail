<?php /** @var string $tab */ ?>
<h1 class="h4 mb-3">Settings</h1>
<nav class="subnav" aria-label="Settings">
    <?php foreach (['profile' => ['Profile', 'settings'], 'smtp' => ['Sending (SMTP)', 'settings/smtp'], 'mailboxes' => ['Receiving (mailboxes)', 'settings/mailboxes'], 'api' => ['API', 'settings/api'], 'deliverability' => ['Deliverability', 'settings/deliverability'], 'health' => ['Setup check', 'settings/health'], 'updates' => ['Updates', 'settings/updates']] as $key => [$label, $path]): ?>
        <a class="<?= $tab === $key ? 'active' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> href="<?= e(url($path)) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
