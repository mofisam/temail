<?php /** @var bool $zip @var array $counts */
require __DIR__ . '/_tabs.php'; ?>
<div class="row g-4"><div class="col-lg-8">
<div class="card mb-4">
    <div class="card-header">Download your data</div>
    <div class="card-body">
        <p class="small text-body-secondary">Keep a copy of your contacts, groups, templates and a summary of past campaigns. Contacts can be loaded again with Contacts → Import; templates with the restore box below.</p>
        <?php if ($zip): ?>
            <a class="btn btn-primary mb-3" href="<?= e(url('settings/backup/download/all')) ?>"><i class="bi bi-download"></i> Download everything (ZIP)</a>
        <?php endif; ?>
        <ul class="list-group">
            <?php foreach ([
                ['contacts', 'Contacts', 'CSV: email, name, phone, company, status, groups and custom fields', $counts['contacts']],
                ['groups', 'Groups', 'CSV: name, description, colour and member count', $counts['groups']],
                ['templates', 'Your templates', 'JSON: subject and design of each template you made', $counts['templates']],
                ['campaigns', 'Campaign summary', 'CSV: one line per campaign with sent, opened and clicked', $counts['campaigns']],
            ] as [$key, $label, $hint, $n]): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center gap-3">
                    <div><div class="fw-semibold"><?= e($label) ?> <span class="text-body-secondary fw-normal">(<?= number_format((int) $n) ?>)</span></div><div class="small text-body-secondary"><?= e($hint) ?></div></div>
                    <a class="btn btn-sm btn-outline-secondary text-nowrap" href="<?= e(url('settings/backup/download/' . $key)) ?>">Download</a>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (!$zip): ?><div class="form-text mt-2">One-click ZIP is not available because this server has no ZIP support. Download the files one by one.</div><?php endif; ?>
    </div>
</div>
<div class="card">
    <div class="card-header">Restore templates</div>
    <div class="card-body">
        <p class="small text-body-secondary">Upload a <code>templates.json</code> from a backup. Templates are added alongside the ones you have; a name that already exists gets "(restored)" added.</p>
        <form method="post" action="<?= e(url('settings/backup/templates')) ?>" enctype="multipart/form-data" class="d-flex flex-wrap gap-2">
            <?= csrf_field() ?>
            <input class="form-control" style="max-width:22rem" type="file" name="file" accept=".json,application/json" required aria-label="templates.json">
            <button class="btn btn-outline-primary">Restore templates</button>
        </form>
    </div>
</div>
</div></div>
