<?php /** @var array $releases @var string $maxUpload */ $link = old('dl_link'); ?>
<h1 class="h4 mb-1"><?= e(t('Releases')) ?></h1>
<p class="text-body-secondary"><?= th('The self-hosted package your buyers download. Build it on your computer with :cmd, then upload :file here.', ['cmd' => '<code>php tools/build_editions.php --server=https://temailbox.com</code>', 'file' => '<code>temailbox-selfhosted.zip</code>']) ?></p>
<?php if ($link): ?>
    <div class="alert alert-success"><div class="fw-semibold mb-1"><?= e(t('Download link (works for 7 days)')) ?></div>
        <input class="form-control font-monospace" readonly onclick="this.select()" value="<?= $link ?>" aria-label="<?= e(t('Download link')) ?>">
        <div class="small mt-1"><?= e(t('Send it to a customer whose license you granted without payment. Paid buyers get their download on their receipt page.')) ?></div></div>
<?php endif; ?>
<div class="card mb-4"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th><?= e(t('Version')) ?></th><th><?= e(t('Uploaded')) ?></th><th><?= e(t('Size')) ?></th><th><?= e(t('Checksum (SHA-256)')) ?></th><th></th></tr></thead>
    <tbody>
    <?php if (!$releases): ?><tr><td colspan="5" class="text-body-secondary p-4"><?= e(t('No release uploaded yet. Until you upload one, buyers on the self-hosted edition cannot download :app.', ['app' => app_name()])) ?></td></tr><?php endif; ?>
    <?php foreach ($releases as $r): ?>
        <tr>
            <td><strong><?= e($r['version']) ?></strong> <?= (int) $r['is_current'] === 1 ? '<span class="badge text-bg-success">' . e(t('Buyers get this')) . '</span>' : '' ?>
                <?php if ($r['notes']): ?><div class="small text-body-secondary"><?= e($r['notes']) ?></div><?php endif; ?></td>
            <td class="small"><?= e(human_date($r['created_at'], user_tz())) ?></td>
            <td class="small"><?= e(number_format((int) $r['size_bytes'] / 1048576, 1)) ?> <?= e(t('MB')) ?></td>
            <td class="small font-monospace text-break" style="max-width:16rem"><?= e(substr((string) $r['sha256'], 0, 16)) ?>…</td>
            <td class="text-end text-nowrap">
                <?php if ((int) $r['is_current'] !== 1): ?>
                    <form class="d-inline" method="post" action="<?= e(url('admin/releases/' . (int) $r['id'] . '/current')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary"><?= e(t('Make current')) ?></button></form>
                    <form class="d-inline" method="post" action="<?= e(url('admin/releases/' . (int) $r['id'] . '/delete')) ?>" data-confirm="<?= e(t('Delete version :v?', ['v' => $r['version']])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><?= e(t('Delete')) ?></button></form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php if ($releases): ?><div class="card-footer"><form method="post" action="<?= e(url('admin/releases/link')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-link-45deg"></i> <?= e(t('Create a 7-day download link')) ?></button></form></div><?php endif; ?>
</div>
<div class="card"><div class="card-header fw-semibold"><?= e(t('Upload a new version')) ?></div>
<form class="card-body row g-3" method="post" enctype="multipart/form-data" action="<?= e(url('admin/releases')) ?>">
    <?= csrf_field() ?>
    <div class="col-sm-4"><label class="form-label" for="version"><?= e(t('Version')) ?></label><input class="form-control" id="version" name="version" value="<?= old('version') ?>" placeholder="1.0.0" maxlength="30" required></div>
    <div class="col-sm-8"><label class="form-label" for="notes"><?= e(t('What changed')) ?> <span class="text-body-secondary small"><?= e(t('(optional)')) ?></span></label><input class="form-control" id="notes" name="notes" value="<?= old('notes') ?>" maxlength="500"></div>
    <div class="col-12"><label class="form-label" for="package"><?= e(t('Package (zip)')) ?></label><input class="form-control" type="file" id="package" name="package" accept=".zip,application/zip" required>
        <div class="form-text"><?= e(t('This server accepts uploads up to :max. We check that it is the customer package and does not contain admin or payment code.', ['max' => $maxUpload])) ?></div></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="mc" name="make_current" value="1" checked><label class="form-check-label" for="mc"><?= e(t('Make this the version buyers download')) ?></label></div></div>
    <div class="col-12"><button class="btn btn-primary"><?= e(t('Upload')) ?></button></div>
</form></div>
