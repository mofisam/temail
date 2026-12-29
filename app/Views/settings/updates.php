<?php /** @var string $version @var string[] $pending @var array $history */
require __DIR__ . '/_tabs.php'; $tz = user_tz(); ?>
<div class="card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div><div class="text-body-secondary small"><?= e(t('Installed version')) ?></div><div class="h4 mb-0">TEmailBox <?= e($version) ?></div></div>
        <?php if ($pending): ?>
            <form method="post" action="<?= e(url('settings/updates/run')) ?>" data-confirm="<?= e(t('Update the database now? Back it up first if you have not.')) ?>"><?= csrf_field() ?>
                <button class="btn btn-primary"><i class="bi bi-arrow-repeat"></i> <?= e(t('Update database (:n)', ['n' => count($pending)])) ?></button></form>
        <?php else: ?>
            <span class="badge text-bg-success fs-6"><?= e(t('Database is up to date')) ?></span>
        <?php endif; ?>
    </div>
    <?php if ($pending): ?>
        <div class="alert alert-warning mt-3 mb-0 small"><strong><?= e(t('The files are newer than the database.')) ?></strong> <?= e(t('Back up your database, then press the button. Waiting changes:')) ?>
            <ul class="mb-0"><?php foreach ($pending as $p): ?><li><code><?= e($p) ?></code></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
</div></div>

<div class="card mb-3"><div class="card-body small">
    <h2 class="h6"><?= e(t('How to update')) ?></h2>
    <ol class="mb-0">
        <li><?= th('Back up the database and the :dir folder.', ['dir' => '<code>storage/uploads</code>']) ?></li>
        <li><?= th('Upload the new files over the old ones. :not overwrite :env or :cfg.', ['not' => '<strong>' . e(t('Do not')) . '</strong>', 'env' => '<code>.env</code>', 'cfg' => '<code>config/config.php</code>']) ?></li>
        <li><?= th('Open this page and press :btn (or run :cmd).', ['btn' => '<strong>' . e(t('Update database')) . '</strong>', 'cmd' => '<code>php cron/migrate.php</code>']) ?></li>
        <li><?= th('Open :menu and confirm nothing is red.', ['menu' => '<strong>' . e(t('Settings → Setup check')) . '</strong>']) ?></li>
    </ol>
</div></div>

<?php if ($history): ?>
<div class="card"><div class="card-header fw-semibold"><?= e(t('Recent database changes')) ?></div>
    <ul class="list-group list-group-flush small">
        <?php foreach ($history as $h): ?><li class="list-group-item d-flex justify-content-between"><code><?= e($h['filename']) ?></code><span class="text-body-secondary"><?= e(human_date($h['applied_at'], $tz)) ?></span></li><?php endforeach; ?>
    </ul></div>
<?php endif; ?>
