<?php /** @var array $r */
use App\Services\ReportService as R;
$tz = user_tz();
$t = $r['totals'];
$max = max(1, ...array_column($r['daily'], 'sent'));
$n = count($r['daily']);
$stat = fn(string $label, int $v, string $sub = '') => '<div class="col-6 col-md-4 col-xl-2"><div class="stat"><div class="stat-n">' . number_format($v) . '</div><div class="stat-l">' . e(t($label)) . ($sub !== '' ? ' · ' . e($sub) : '') . '</div></div></div>';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Reports')) ?></h1>
    <div class="d-flex gap-2 align-items-center">
        <div class="btn-group btn-group-sm">
            <?php foreach (R::PERIODS as $d): ?><a class="btn <?= $r['days'] === $d ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e(url('reports?days=' . $d)) ?>"><?= e(t('Last :n days', ['n' => $d])) ?></a><?php endforeach; ?>
        </div>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('reports/compare')) ?>"><?= e(t('Compare campaigns')) ?></a>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('suppression')) ?>"><?= e(t('Do-not-email list (:n)', ['n' => number_format($r['contacts']['suppressed'])])) ?></a>
    </div>
</div>

<div class="row g-3 mb-4">
    <?= $stat('Emails sent', $t['sent']) ?>
    <?= $stat('Opened', $t['opened'], R::rate($t['opened'], $t['sent'])) ?>
    <?= $stat('Clicked', $t['clicked'], R::rate($t['clicked'], $t['sent'])) ?>
    <?= $stat('Bounced', $t['bounced'], R::rate($t['bounced'], $t['sent'])) ?>
    <?= $stat('Unsubscribed', $t['unsub'], R::rate($t['unsub'], $t['sent'])) ?>
    <?= $stat('Replies', $r['replies']) ?>
</div>

<div class="card mb-4"><div class="card-header fw-semibold"><?= e(t('Emails per day')) ?> <span class="small text-body-secondary fw-normal"><?= e(t('(light = sent, dark = opened)')) ?></span></div>
<div class="card-body">
    <?php if ($t['sent'] === 0): ?>
        <p class="text-body-secondary text-center mb-0 py-4"><?= e(t('Nothing was sent in this period.')) ?></p>
    <?php else: ?>
    <div class="d-flex align-items-end gap-1" style="height:160px" role="img" aria-label="<?= e(t('Emails sent per day')) ?>">
        <?php foreach ($r['daily'] as $d):
            $h = (int) round($d['sent'] / $max * 100);
            $o = $d['sent'] > 0 ? (int) round($d['opened'] / $d['sent'] * 100) : 0; ?>
            <div class="flex-fill d-flex align-items-end" style="height:100%;min-width:2px" title="<?= e(t(':date: :s sent, :o opened', ['date' => $d['date'], 's' => (int) $d['sent'], 'o' => (int) $d['opened']])) ?>">
                <div class="w-100 rounded-top position-relative overflow-hidden" style="height:<?= max($d['sent'] > 0 ? 2 : 0, $h) ?>%;background:var(--bs-primary-border-subtle,#9ec5fe)">
                    <div class="position-absolute bottom-0 start-0 w-100" style="height:<?= $o ?>%;background:var(--bs-primary,#0d6efd)"></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="d-flex justify-content-between small text-body-secondary mt-1"><span><?= e($r['daily'][0]['date']) ?></span><span><?= e(t('peak :n/day', ['n' => number_format($max)])) ?></span><span><?= e($r['daily'][$n - 1]['date']) ?></span></div>
    <?php endif; ?>
</div></div>

<?php if (!empty($best)): ?>
<div class="alert alert-info"><i class="bi bi-clock"></i> <?= e(t('Most opens happen around :time (:n% of all opens). Try scheduling campaigns shortly before then.', ['time' => \App\Services\CampaignAnalytics::hourLabel($best['hour']), 'n' => $best['share']])) ?></div>
<?php endif; ?>
<div class="row g-3">
    <div class="col-xl-8"><div class="card h-100"><div class="card-header fw-semibold"><?= e(t('Campaigns in this period')) ?></div>
        <?php if (!$r['campaigns']): ?><div class="card-body text-body-secondary"><?= e(t('No campaigns sent in this period.')) ?></div><?php else: ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th><?= e(t('Campaign')) ?></th><th class="text-end"><?= e(t('Sent')) ?></th><th class="text-end"><?= e(t('Opened')) ?></th><th class="text-end"><?= e(t('Clicked')) ?></th><th class="text-end"><?= e(t('Bounced')) ?></th><th class="text-end"><?= e(t('Unsub.')) ?></th></tr></thead>
            <tbody><?php foreach ($r['campaigns'] as $c): $s = (int) $c['sent']; ?>
                <tr><td><a class="text-decoration-none" href="<?= e(url('campaigns/' . (int) $c['id'])) ?>"><?= e($c['name']) ?></a> <?= status_badge($c['status']) ?></td>
                    <td class="text-end"><?= number_format($s) ?></td>
                    <td class="text-end"><?= number_format((int) $c['opened']) ?> <span class="text-body-secondary small"><?= e(R::rate((int) $c['opened'], $s)) ?></span></td>
                    <td class="text-end"><?= number_format((int) $c['clicked']) ?> <span class="text-body-secondary small"><?= e(R::rate((int) $c['clicked'], $s)) ?></span></td>
                    <td class="text-end"><?= number_format((int) $c['bounced']) ?></td>
                    <td class="text-end"><?= number_format((int) $c['unsub']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header fw-semibold"><?= e(t('Contacts')) ?></div><div class="card-body">
        <dl class="row mb-0 small">
            <?php foreach ($r['contacts']['by_status'] as $st => $cnt): ?><dt class="col-7"><?= e(t(ucfirst($st))) ?></dt><dd class="col-5 text-end mb-1"><?= number_format($cnt) ?></dd><?php endforeach; ?>
            <dt class="col-7 border-top pt-2"><?= e(t('New in this period')) ?></dt><dd class="col-5 text-end border-top pt-2"><?= number_format($r['contacts']['new']) ?></dd>
        </dl>
    </div></div></div>
    <div class="col-xl-6"><div class="card h-100"><div class="card-header fw-semibold"><?= e(t('Most clicked links')) ?></div>
        <?php if (!$r['links']): ?><div class="card-body text-body-secondary"><?= e(t('No clicks yet.')) ?></div><?php else: ?>
        <ul class="list-group list-group-flush small"><?php foreach ($r['links'] as $l): ?>
            <li class="list-group-item d-flex justify-content-between gap-2"><span class="text-truncate"><?= e($l['url']) ?></span><span class="badge text-bg-light border"><?= number_format((int) $l['clicks']) ?></span></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </div></div>
    <div class="col-xl-6"><div class="card h-100"><div class="card-header fw-semibold"><?= e(t('Recent bounces')) ?></div>
        <?php if (!$r['bounces']): ?><div class="card-body text-body-secondary"><?= e(t('No bounces in this period.')) ?></div><?php else: ?>
        <ul class="list-group list-group-flush small"><?php foreach ($r['bounces'] as $b): ?>
            <li class="list-group-item"><div class="d-flex justify-content-between"><span class="fw-semibold"><?= e($b['email']) ?></span><?= status_badge($b['status']) ?></div>
                <div class="text-body-secondary text-truncate"><?= e((string) $b['error_message']) ?></div></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </div></div>
</div>
<p class="small text-body-secondary mt-3"><?= e(t('Opens are counted when the recipient\'s mail app loads the tracking image, so some real opens are missed and some privacy features count opens that did not happen. Treat open rates as a guide. Days are shown in :tz.', ['tz' => $tz])) ?></p>
