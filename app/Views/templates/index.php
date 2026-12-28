<?php /** @var array $templates @var string $q */ ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Templates')) ?></h1>
    <a class="btn btn-primary" href="<?= e(url('templates/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('New template')) ?></a>
</div>

<form class="mb-3" method="get" action="<?= e(url('templates')) ?>">
    <div class="input-group" style="max-width:26rem">
        <input class="form-control" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search templates')) ?>">
        <button class="btn btn-outline-secondary"><i class="bi bi-search"></i></button>
    </div>
</form>

<?php if (!$templates): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5">
        <i class="bi bi-file-earmark-richtext fs-1"></i>
        <p class="mt-2 mb-3"><?= e($q !== '' ? t('No templates match your search.') : t('No templates yet. Start from a ready-made layout.')) ?></p>
        <?php if ($q === ''): ?><a class="btn btn-primary" href="<?= e(url('templates/create')) ?>"><?= e(t('Create your first template')) ?></a><?php endif; ?>
    </div></div>
<?php endif; ?>

<div class="row g-3">
<?php foreach ($templates as $t): ?>
    <div class="col-md-6 col-xl-4">
        <div class="card h-100 tp-card">
            <?php if (!empty($t['html_body'])): ?>
                <a class="tp-thumb" href="<?= e(url('templates/' . (int) $t['id'] . '/edit')) ?>" tabindex="-1" aria-hidden="true"><iframe sandbox="" loading="lazy" tabindex="-1" title="" srcdoc="<?= e('<base target="_blank"><style>body{margin:0}</style>' . $t['html_body']) ?>"></iframe></a>
            <?php endif; ?>
            <div class="card-body">
                <h2 class="h6 mb-1"><a class="text-decoration-none" href="<?= e(url('templates/' . (int) $t['id'] . '/edit')) ?>"><?= e($t['name']) ?></a></h2>
                <?php if ($t['category']): ?><span class="badge text-bg-light border mb-1"><?= e($t['category']) ?></span><?php endif; ?>
                <p class="small text-body-secondary mb-1"><?= e(t('Subject:')) ?> <?= e($t['subject']) ?></p>
                <p class="small text-body-secondary mb-0"><?= e(t('Updated :date', ['date' => human_date($t['updated_at'], user_tz(), 'd M Y, H:i')])) ?></p>
            </div>
            <div class="card-footer d-flex gap-2">
                <a class="btn btn-sm btn-outline-primary" href="<?= e(url('templates/' . (int) $t['id'] . '/edit')) ?>"><?= e(t('Edit')) ?></a>
                <form method="post" action="<?= e(url('templates/' . (int) $t['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><?= e(t('Duplicate')) ?></button></form>
                <form method="post" class="ms-auto" action="<?= e(url('templates/' . (int) $t['id'] . '/delete')) ?>" data-confirm="<?= e(t('Delete this template? Campaigns made from it are not affected.')) ?>">
                    <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><?= e(t('Delete')) ?></button></form>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>
