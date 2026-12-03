<?php /** @var string $version @var string[] $pending @var array $history */
require __DIR__ . '/_tabs.php'; $tz = user_tz(); ?>
<div class="card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div><div class="text-body-secondary small">Installed version</div><div class="h4 mb-0">Temail <?= e($version) ?></div></div>
        <?php if ($pending): ?>
            <form method="post" action="<?= e(url('settings/updates/run')) ?>" data-confirm="Update the database now? Back it up first if you have not."><?= csrf_field() ?>
                <button class="btn btn-primary"><i class="bi bi-arrow-repeat"></i> Update database (<?= count($pending) ?>)</button></form>
        <?php else: ?>
            <span class="badge text-bg-success fs-6">Database is up to date</span>
        <?php endif; ?>
    </div>
    <?php if ($pending): ?>
        <div class="alert alert-warning mt-3 mb-0 small"><strong>The files are newer than the database.</strong> Back up your database, then press the button. Waiting changes:
            <ul class="mb-0"><?php foreach ($pending as $p): ?><li><code><?= e($p) ?></code></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
</div></div>

<div class="card mb-3"><div class="card-body small">
    <h2 class="h6">How to update</h2>
    <ol class="mb-0">
        <li>Back up the database and the <code>storage/uploads</code> folder.</li>
        <li>Upload the new files over the old ones. <strong>Do not</strong> overwrite <code>.env</code> or <code>config/config.php</code>.</li>
        <li>Open this page and press <strong>Update database</strong> (or run <code>php cron/migrate.php</code>).</li>
        <li>Open <strong>Settings → Setup check</strong> and confirm nothing is red.</li>
    </ol>
</div></div>

<?php if ($history): ?>
<div class="card"><div class="card-header fw-semibold">Recent database changes</div>
    <ul class="list-group list-group-flush small">
        <?php foreach ($history as $h): ?><li class="list-group-item d-flex justify-content-between"><code><?= e($h['filename']) ?></code><span class="text-body-secondary"><?= e(human_date($h['applied_at'], $tz)) ?></span></li><?php endforeach; ?>
    </ul></div>
<?php endif; ?>
