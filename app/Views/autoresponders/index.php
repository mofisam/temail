<?php /** @var array $items */ ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Autoresponders')) ?></h1>
    <a class="btn btn-primary" href="<?= e(url('autoresponders/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('New autoresponder')) ?></a>
</div>
<p class="text-body-secondary"><?= e(t('A series of emails sent automatically after someone joins a group: for example a welcome email right away, a tip after 2 days and an offer after a week.')) ?></p>

<?php if (!$items): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5"><i class="bi bi-arrow-repeat fs-1"></i>
        <p class="mt-2 mb-3"><?= e(t('No autoresponders yet.')) ?></p><a class="btn btn-primary" href="<?= e(url('autoresponders/create')) ?>"><?= e(t('Create a welcome series')) ?></a></div></div>
<?php else: ?>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th><?= e(t('Name')) ?></th><th><?= e(t('Starts when someone joins')) ?></th><th class="text-end"><?= e(t('Emails')) ?></th><th class="text-end"><?= e(t('In progress')) ?></th><th class="text-end"><?= e(t('Finished')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $a): ?>
        <tr>
            <td><a class="fw-semibold text-decoration-none" href="<?= e(url('autoresponders/' . (int) $a['id'] . '/edit')) ?>"><?= e($a['name']) ?></a>
                <?= (int) $a['is_active'] ? '<span class="badge text-bg-success">' . e(t('on')) . '</span>' : '<span class="badge text-bg-secondary">' . e(t('off')) . '</span>' ?></td>
            <td><?= e($a['group_name']) ?></td>
            <td class="text-end"><?= (int) $a['steps'] ?></td>
            <td class="text-end"><?= number_format((int) $a['in_progress']) ?></td>
            <td class="text-end"><?= number_format((int) $a['finished']) ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('autoresponders/' . (int) $a['id'] . '/edit')) ?>"><?= e(t('Edit')) ?></a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
<?php endif; ?>
