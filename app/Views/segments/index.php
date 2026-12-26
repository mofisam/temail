<?php /** @var array $segments @var array $names @var array $used */ ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Segments')) ?></h1>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= e(url('groups')) ?>"><?= e(t('Groups')) ?></a>
        <a class="btn btn-primary" href="<?= e(url('segments/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('New segment')) ?></a>
    </div>
</div>
<p class="text-body-secondary"><?= e(t('A segment narrows the groups of a campaign to the contacts that match some conditions, for example people who opened a recent email, or who joined this week. Pick it in step 2 of a campaign.')) ?></p>

<?php if (!$segments): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5">
        <i class="bi bi-funnel fs-1"></i><p class="mt-2 mb-0"><?= e(t('No segments yet. Create your first one.')) ?></p>
    </div></div>
<?php endif; ?>

<div class="row g-3">
<?php foreach ($segments as $s): $n = (int) ($used[(int) $s['id']] ?? 0); ?>
    <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <h2 class="h6 mb-1"><?= e($s['name']) ?></h2>
            <span class="badge text-bg-light border"><?= e($s['match_type'] === 'any' ? t('Any condition') : t('All conditions')) ?></span>
        </div>
        <ul class="small ps-3 mb-2">
            <?php foreach ($s['conditions'] as $cond): ?><li><?= e(\App\Services\SegmentRules::describe($cond, $names)) ?></li><?php endforeach; ?>
        </ul>
        <?php if ($n > 0): ?><div class="small text-body-secondary mb-2"><?= e(t('Used by :n unsent campaign(s).', ['n' => $n])) ?></div><?php endif; ?>
        <div class="d-flex gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('segments/' . (int) $s['id'] . '/edit')) ?>"><?= e(t('Edit')) ?></a>
            <form method="post" action="<?= e(url('segments/' . (int) $s['id'] . '/delete')) ?>" data-confirm="<?= e(t('Delete the segment ":name"? Unsent campaigns that use it will go to the whole groups instead.', ['name' => $s['name']])) ?>">
                <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><?= e(t('Delete')) ?></button>
            </form>
        </div>
    </div></div></div>
<?php endforeach; ?>
</div>
