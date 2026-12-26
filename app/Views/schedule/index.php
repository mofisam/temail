<?php /** @var string $tz @var array $byDay @var string $today @var array $active @var array $recent @var int $drafts @var int $overdue */
$row = function (array $c) use ($tz): void { ?>
    <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="min-w-0">
            <span class="fw-semibold"><?= e(human_date($c['scheduled_at'] ?: $c['started_at'], $tz, 'H:i')) ?></span>
            <a class="ms-2 text-decoration-none" href="<?= e(url('campaigns/' . (int) $c['id'])) ?>"><?= e($c['name']) ?></a>
            <?php if (($c['kind'] ?? 'bulk') === 'direct'): ?><span class="badge text-bg-light border"><?= e(t('Message')) ?></span><?php endif; ?>
            <?php if ($c['repeat_rule'] !== 'none'): ?><span class="badge text-bg-light border"><i class="bi bi-arrow-repeat"></i> <?= e($c['repeat_rule']) ?></span><?php endif; ?>
            <?php if ($c['last_error']): ?><div class="small text-danger"><?= e(t((string) $c['last_error'])) ?></div><?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if ((int) $c['total_recipients'] > 0): ?><span class="small text-body-secondary"><?= e(t(':n people', ['n' => number_format((int) $c['total_recipients'])])) ?></span><?php endif; ?>
            <?= status_badge((string) $c['status']) ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('campaigns/' . (int) $c['id'])) ?>"><?= e(t('Open')) ?></a>
        </div>
    </li>
<?php }; ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Schedule')) ?></h1>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= e(url('calendar')) ?>"><i class="bi bi-calendar3"></i> <?= e(t('Calendar')) ?></a>
        <a class="btn btn-outline-primary" href="<?= e(url('compose')) ?>"><i class="bi bi-pencil-square"></i> <?= e(t('Compose')) ?></a>
        <a class="btn btn-primary" href="<?= e(url('campaigns/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('New campaign')) ?></a>
    </div>
</div>
<p class="text-body-secondary small"><?= e(t('Times are in :tz. Change your time zone in Settings → Profile.', ['tz' => $tz])) ?></p>

<?php if ($overdue > 0): ?>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> <?= th($overdue === 1 ? '1 scheduled send is more than 15 minutes late. The cron job that sends mail may not be running. See :link.' : ':n scheduled sends are more than 15 minutes late. The cron job that sends mail may not be running. See :link.', ['n' => (string) (int) $overdue, 'link' => '<a href="' . e(url('settings/health')) . '">' . e(t('Setup check')) . '</a>']) ?></div>
<?php endif; ?>

<?php if ($active): ?>
    <h2 class="h6 mt-4"><?= e(t('Sending now')) ?></h2>
    <div class="card mb-4"><ul class="list-group list-group-flush"><?php foreach ($active as $c) { $row($c); } ?></ul></div>
<?php endif; ?>

<h2 class="h6 mt-4"><?= e(t('Coming up')) ?></h2>
<?php if (!$byDay): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5">
        <i class="bi bi-clock-history fs-1"></i>
        <p class="mt-2 mb-3"><?= e(t('Nothing is scheduled. Plan a campaign for later, or write a message to one person.')) ?></p>
        <a class="btn btn-primary" href="<?= e(url('campaigns/create')) ?>"><?= e(t('New campaign')) ?></a>
        <a class="btn btn-outline-primary" href="<?= e(url('compose')) ?>"><?= e(t('Compose')) ?></a>
    </div></div>
<?php endif; ?>
<?php foreach ($byDay as $day => $items): ?>
    <div class="fw-semibold small mt-3 mb-1"><?= e(t(\App\Services\CalendarRules::dayLabel((string) $day, $today))) ?></div>
    <div class="card mb-2"><ul class="list-group list-group-flush"><?php foreach ($items as $c) { $row($c); } ?></ul></div>
<?php endforeach; ?>
<?php if ($drafts > 0): ?>
    <p class="small mt-3"><?= th(':link with no send time yet.', ['link' => '<a href="' . e(url('campaigns?status=draft')) . '">' . e($drafts === 1 ? t('1 draft') : t(':n drafts', ['n' => (string) (int) $drafts])) . '</a>']) ?></p>
<?php endif; ?>

<?php if ($recent): ?>
    <h2 class="h6 mt-4"><?= e(t('Recently finished')) ?></h2>
    <div class="card mb-4"><ul class="list-group list-group-flush"><?php foreach ($recent as $c): ?>
        <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><a class="text-decoration-none" href="<?= e(url('campaigns/' . (int) $c['id'])) ?>"><?= e($c['name']) ?></a>
                <span class="small text-body-secondary ms-2"><?= e(human_date($c['completed_at'] ?: ($c['started_at'] ?: $c['scheduled_at']), $tz)) ?></span></div>
            <?= status_badge((string) $c['status']) ?>
        </li>
    <?php endforeach; ?></ul></div>
<?php endif; ?>
