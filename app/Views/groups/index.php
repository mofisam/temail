<?php /** @var array $groups */ ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Groups')) ?></h1>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?= e(url('segments')) ?>"><i class="bi bi-funnel"></i> <?= e(t('Segments')) ?></a>
    <button class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#new-group"><i class="bi bi-plus-lg"></i> <?= e(t('New group')) ?></button></div>
</div>
<p class="text-body-secondary"><?= e(t('Organise contacts into lists, then pick one or more groups as the audience of a campaign. A contact can be in several groups.')) ?></p>

<form class="card border-primary mb-4 collapse" id="new-group" method="post" action="<?= e(url('groups')) ?>">
    <?= csrf_field() ?>
    <div class="card-body row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label small mb-0"><?= e(t('Name')) ?></label><input class="form-control" name="name" required maxlength="120"></div>
        <div class="col-md-5"><label class="form-label small mb-0"><?= e(t('Description (optional)')) ?></label><input class="form-control" name="description" maxlength="255"></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-0"><?= e(t('Colour')) ?></label><input class="form-control form-control-color w-100" type="color" name="color" value="#0d6efd"></div>
        <div class="col-6 col-md-2 d-grid"><button class="btn btn-primary"><?= e(t('Create')) ?></button></div>
    </div>
</form>

<?php if (!$groups): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5">
        <i class="bi bi-collection fs-1"></i><p class="mt-2 mb-0"><?= e(t('No groups yet. Create your first one.')) ?></p>
    </div></div>
<?php endif; ?>

<div class="row g-3">
<?php foreach ($groups as $g): ?>
    <div class="col-md-6 col-xl-4">
        <div class="card h-100" style="border-top:4px solid <?= e($g['color']) ?>">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <h2 class="h6 mb-1"><?= e($g['name']) ?></h2>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-light" data-bs-toggle="dropdown" aria-label="<?= e(t('Group actions')) ?>"><i class="bi bi-three-dots"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="<?= e(url('contacts?group=' . (int) $g['id'])) ?>"><i class="bi bi-people"></i> <?= e(t('View contacts')) ?></a></li>
                            <li><a class="dropdown-item" href="<?= e(url('contacts/export?group=' . (int) $g['id'])) ?>"><i class="bi bi-download"></i> <?= e(t('Export')) ?></a></li>
                            <li><button class="dropdown-item" data-bs-toggle="collapse" data-bs-target="#edit<?= (int) $g['id'] ?>"><i class="bi bi-pencil"></i> <?= e(t('Edit')) ?></button></li>
                            <li>
                                <form method="post" action="<?= e(url('groups/' . (int) $g['id'] . '/delete')) ?>" data-confirm="<?= e(t('Delete the group ":name"? The contacts in it are kept.', ['name' => $g['name']])) ?>">
                                    <?= csrf_field() ?><button class="dropdown-item text-danger"><i class="bi bi-trash"></i> <?= e(t('Delete')) ?></button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
                <?php if ($g['description']): ?><p class="small text-body-secondary mb-2"><?= e($g['description']) ?></p><?php endif; ?>
                <div class="d-flex gap-4">
                    <div><div class="fs-4 fw-semibold"><?= number_format((int) $g['total']) ?></div><div class="small text-body-secondary"><?= e(t('Contacts')) ?></div></div>
                    <div><div class="fs-4 fw-semibold"><?= number_format((int) $g['subscribed']) ?></div><div class="small text-body-secondary"><?= e(t('Can be emailed')) ?></div></div>
                </div>
            </div>
            <form class="card-footer collapse" id="edit<?= (int) $g['id'] ?>" method="post" action="<?= e(url('groups/' . (int) $g['id'])) ?>">
                <?= csrf_field() ?>
                <div class="row g-2">
                    <div class="col-12"><input class="form-control form-control-sm" name="name" value="<?= e($g['name']) ?>" required maxlength="120" aria-label="<?= e(t('Name')) ?>"></div>
                    <div class="col-12"><input class="form-control form-control-sm" name="description" value="<?= e($g['description'] ?? '') ?>" maxlength="255" placeholder="<?= e(t('Description')) ?>" aria-label="<?= e(t('Description')) ?>"></div>
                    <div class="col-4"><input class="form-control form-control-sm form-control-color w-100" type="color" name="color" value="<?= e($g['color']) ?>" aria-label="<?= e(t('Colour')) ?>"></div>
                    <div class="col-8 d-grid"><button class="btn btn-sm btn-primary"><?= e(t('Save')) ?></button></div>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>
</div>
