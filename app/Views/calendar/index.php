<?php /** @var int $year @var int $month @var array $weeks @var array $days @var string $today @var string $prev @var string $next @var string $tz @var string $thisMonth */
$monthName = (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('F Y');
$cls = ['scheduled' => 'primary', 'sending' => 'info', 'completed' => 'success', 'paused' => 'warning', 'failed' => 'danger', 'cancelled' => 'secondary'];
$future = static fn(string $d): bool => $d >= $today;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Calendar')) ?></h1>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= e(url('schedule')) ?>"><i class="bi bi-clock-history"></i> <?= e(t('Schedule')) ?></a>
        <a class="btn btn-outline-primary" href="<?= e(url('compose')) ?>"><i class="bi bi-pencil-square"></i> <?= e(t('Compose')) ?></a>
        <a class="btn btn-primary" href="<?= e(url('campaigns/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('New campaign')) ?></a>
    </div>
</div>

<div class="d-flex align-items-center gap-2 mb-2">
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('calendar?month=' . $prev)) ?>" aria-label="<?= e(t('Previous month')) ?>"><i class="bi bi-chevron-left"></i></a>
    <h2 class="h5 mb-0 flex-grow-1 text-center" aria-live="polite"><?= e($monthName) ?></h2>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('calendar?month=' . $next)) ?>" aria-label="<?= e(t('Next month')) ?>"><i class="bi bi-chevron-right"></i></a>
    <?php if ($thisMonth !== sprintf('%04d-%02d', $year, $month)): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('calendar')) ?>"><?= e(t('Today')) ?></a><?php endif; ?>
</div>
<p class="small text-body-secondary"><?= e(t('Times are in :tz. Dashed items are the next runs of a repeating campaign.', ['tz' => $tz])) ?></p>

<div class="cal" role="grid" aria-label="<?= e($monthName) ?>">
    <div class="cal-head" role="row"><?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d): ?><div role="columnheader"><?= e(t($d)) ?></div><?php endforeach; ?></div>
    <?php foreach ($weeks as $week): ?>
        <div class="cal-week" role="row">
        <?php foreach ($week as $d):
            $items = $days[$d['date']] ?? [];
            $isToday = $d['date'] === $today; ?>
            <div class="cal-day <?= $d['inMonth'] ? '' : 'out' ?> <?= $isToday ? 'today' : '' ?>" role="gridcell">
                <div class="cal-num">
                    <span><?= (int) substr($d['date'], 8, 2) ?></span>
                    <?php if ($future($d['date'])): ?>
                        <span class="cal-add">
                            <a href="<?= e(url('compose?date=' . $d['date'])) ?>" title="<?= e(t('Compose a message for :date', ['date' => $d['date']])) ?>" aria-label="<?= e(t('Compose a message for :date', ['date' => $d['date']])) ?>"><i class="bi bi-pencil-square"></i></a>
                            <a href="<?= e(url('campaigns/create?date=' . $d['date'])) ?>" title="<?= e(t('New campaign on :date', ['date' => $d['date']])) ?>" aria-label="<?= e(t('New campaign on :date', ['date' => $d['date']])) ?>"><i class="bi bi-plus-lg"></i></a>
                        </span>
                    <?php endif; ?>
                </div>
                <?php foreach (array_slice($items, 0, 3) as $it): ?>
                    <a class="cal-item text-bg-<?= e($cls[$it['status']] ?? 'secondary') ?> <?= $it['projected'] ? 'proj' : '' ?>" href="<?= e(url('campaigns/' . $it['id'])) ?>" title="<?= e($it['time'] . ' · ' . $it['name']) ?>">
                        <?= e($it['time']) ?> <?= e($it['name']) ?>
                    </a>
                <?php endforeach; ?>
                <?php if (count($items) > 3): ?><span class="cal-more"><?= e(t('+:n more', ['n' => count($items) - 3])) ?></span><?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div>

<h2 class="h6 mt-4"><?= e(t('This month, in order')) ?></h2>
<?php $any = false; ?>
<div class="card"><ul class="list-group list-group-flush">
<?php foreach ($days as $date => $items):
    if (substr((string) $date, 0, 7) !== sprintf('%04d-%02d', $year, $month)) { continue; }
    foreach ($items as $it): $any = true; ?>
    <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
        <div><span class="fw-semibold"><?= e((new DateTimeImmutable((string) $date))->format('D j M')) ?></span> <?= e($it['time']) ?>
            <a class="ms-2 text-decoration-none" href="<?= e(url('campaigns/' . $it['id'])) ?>"><?= e($it['name']) ?></a>
            <?php if ($it['kind'] === 'direct'): ?><span class="badge text-bg-light border"><?= e(t('Message')) ?></span><?php endif; ?>
            <?php if ($it['projected']): ?><span class="badge text-bg-light border"><?= e(t('repeat')) ?></span><?php endif; ?></div>
        <?= status_badge($it['projected'] ? 'scheduled' : $it['status']) ?>
    </li>
<?php endforeach; endforeach; ?>
<?php if (!$any): ?><li class="list-group-item text-body-secondary"><?= e(t('Nothing sent or planned this month.')) ?></li><?php endif; ?>
</ul></div>
