<?php /** @var array $c @var array $stats @var array $groups @var ?array $acct @var array $links @var array $recipients @var string $filter @var int $page @var int $pages @var ?int $audience */
$tz = user_tz();
$id = (int) $c['id'];
$status = $c['status'];
$isAuto = ($c['automation_step_id'] ?? null) !== null;
$total = (int) $stats['total'];
$done = $total - (int) $stats['pending'];
$pct = $total > 0 ? (int) floor($done / $total * 100) : 0;
$rate = static fn(int $n, int $d): string => $d > 0 ? number_format($n / $d * 100, 1) . '%' : '—';
$post = function (string $path, string $label, string $cls = 'btn-outline-secondary', string $confirm = '') use ($id): string {
    $label = t($label); $confirm = $confirm !== '' ? t($confirm) : '';
    return '<form method="post" action="' . e(url('campaigns/' . $id . '/' . $path)) . '"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<button class="btn btn-sm ' . $cls . '">' . $label . '</button></form>';
};
$filters = ['' => t('All'), 'pending' => t('Pending'), 'sent' => t('Sent'), 'delivered' => t('Delivered'), 'opened' => t('Opened'), 'clicked' => t('Clicked'),
    'bounced_hard' => t('Bounced'), 'failed' => t('Failed'), 'skipped' => t('Skipped'), 'unsubscribed' => t('Unsubscribed')];
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3" <?= $status === 'sending' ? 'data-autorefresh="15000"' : '' ?>>
    <div>
        <h1 class="h4 mb-1"><?= e($c['name']) ?> <?= status_badge($status) ?></h1>
        <div class="text-body-secondary small"><?= e(t('Subject:')) ?> <?= e($c['subject']) ?><?php if (!empty($c['subject_b'])): ?> <span class="badge text-bg-info"><?= e(t('A/B test')) ?></span><br><?= e(t('Subject B:')) ?> <?= e($c['subject_b']) ?><?php endif; ?></div>
    </div>
    <?php if ($isAuto): ?>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-sm btn-outline-primary" href="<?= e(url('autoresponders')) ?>"><i class="bi bi-arrow-repeat"></i> <?= e(t('Part of an autoresponder')) ?></a>
        <?php if ($total > 0): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url("campaigns/$id/export")) ?>"><i class="bi bi-download"></i> <?= e(t('CSV')) ?></a><?php endif; ?>
    </div>
    <?php else: ?>
    <div class="d-flex flex-wrap gap-2">
        <?php $isDirect = ($c['kind'] ?? 'bulk') === 'direct'; ?>
        <?php if ($isDirect): ?>
            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('compose')) ?>"><i class="bi bi-pencil-square"></i> <?= e(t('New message')) ?></a>
        <?php elseif ($status === 'draft'): ?>
            <a class="btn btn-sm btn-outline-primary" href="<?= e(url("campaigns/$id/edit")) ?>"><?= e(t('Edit')) ?></a>
            <?= $post('send-now', 'Send now', 'btn-primary', 'Queue this campaign for sending on the next cron run?') ?>
        <?php elseif ($status === 'scheduled'): ?>
            <a class="btn btn-sm btn-outline-primary" href="<?= e(url("campaigns/$id/edit")) ?>">Edit</a>
        <?php endif; ?>
        <?php if (in_array($status, ['scheduled', 'sending'], true)): ?><?= $post('pause', 'Pause', 'btn-outline-warning') ?><?php endif; ?>
        <?php if ($status === 'paused'): ?><?= $post('resume', 'Resume', 'btn-success') ?><?php endif; ?>
        <?php if (in_array($status, ['scheduled', 'sending', 'paused'], true)): ?><?= $post('cancel', 'Cancel', 'btn-outline-danger', 'Cancel this campaign? Anything not yet sent will be skipped.') ?><?php endif; ?>
        <?php if (!$isDirect): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('campaigns/create?from=' . $id)) ?>"><?= e(t('Duplicate')) ?></a><?php endif; ?>
        <?php if ($total > 0): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url("campaigns/$id/export")) ?>"><i class="bi bi-download"></i> CSV</a><?php endif; ?>
        <?php if ($status !== 'sending'): ?><?= $post('delete', 'Delete', 'btn-outline-danger', 'Delete this campaign and its whole report? This cannot be undone.') ?><?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($c['last_error']): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e(t((string) $c['last_error'])) ?></div><?php endif; ?>
<?php if ($status === 'scheduled'): ?>
    <div class="alert alert-info"><?= th('Scheduled for :when (:tz). Sending starts on the first cron run after that time.', ['when' => '<strong>' . e(human_date($c['scheduled_at'], $tz)) . '</strong>', 'tz' => e($tz)]) ?>
        <?php if ($audience !== null): ?><?= e(t('About :n contact(s) would receive it now.', ['n' => number_format($audience)])) ?><?php endif; ?></div>
<?php endif; ?>

<?php if ($total > 0): ?>
<div class="card mb-3"><div class="card-body">
    <div class="d-flex justify-content-between small mb-1"><span><?= e(t(':done of :total processed', ['done' => number_format($done), 'total' => number_format($total)])) ?></span><span><?= $pct ?>%</span></div>
    <div class="progress mb-3" style="height:8px" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar <?= $status === 'sending' ? 'progress-bar-striped progress-bar-animated' : '' ?>" style="width:<?= $pct ?>%"></div></div>
    <div class="cp-kpis">
        <?php foreach ([
            ['Sent', $stats['sent'], 'Accepted by the mail server', ''],
            ['Opened', $stats['opened'], 'Unique recipients', $rate($stats['opened'], $stats['sent'])],
            ['Clicked', $stats['clicked'], 'Unique recipients', $rate($stats['clicked'], $stats['sent'])],
            ['Bounced', $stats['bounced'], 'Rejected by the recipient server', $rate($stats['bounced'], $stats['sent'])],
        ] as [$label, $n, $hint, $pc]): ?>
            <div class="cp-kpi" title="<?= e(t($hint)) ?>"><div class="v"><?= number_format((int) $n) ?><?php if ($pc !== ''): ?><span class="pc"><?= e($pc) ?></span><?php endif; ?></div><div class="l"><?= e(t($label)) ?></div></div>
        <?php endforeach; ?>
    </div>
    <div class="cp-mini mt-3">
        <?php foreach ([
            ['Delivered', $stats['delivered'], 'Sent and later opened or clicked (confirmed)', $rate($stats['delivered'], $stats['sent'])],
            ['Failed', $stats['failed'], 'Could not be sent', ''],
            ['Unsubscribed', $stats['unsubscribed'], '', $rate($stats['unsubscribed'], $stats['sent'])],
            ['Skipped', $stats['skipped'], 'Suppressed or cancelled', ''],
        ] as [$label, $n, $hint, $pc]): ?>
            <span title="<?= e($hint !== '' ? t($hint) : '') ?>"><?= e(t($label)) ?> <b><?= number_format((int) $n) ?></b><?= $pc !== '' ? ' · ' . e($pc) : '' ?></span>
        <?php endforeach; ?>
    </div>
    <div class="form-text mt-2"><?= e(t('"Sent" means the receiving mail server accepted the message. Open and click tracking is what confirms a person\'s inbox got it; some mail apps block tracking images, so real opens can be higher.')) ?></div>
</div></div>
<?php endif; ?>

<?php if ($total > 0 && !empty($timeline) && array_sum(array_column($timeline, 'opens')) + array_sum(array_column($timeline, 'clicks')) > 0):
    $tmax = max(1, ...array_column($timeline, 'opens')); $first = \App\Services\CampaignAnalytics::shareWithin($timeline, 1, (int) $stats['opened']); ?>
<div class="card mb-3"><div class="card-header fw-semibold"><?= e(t('Opens over the first 48 hours')) ?> <span class="small text-body-secondary fw-normal"><?= e(t('(one bar per hour after sending started)')) ?></span></div>
    <div class="card-body">
        <div class="d-flex align-items-end gap-1" style="height:120px" role="img" aria-label="<?= e(t('Opens per hour after sending')) ?>">
            <?php foreach ($timeline as $p): ?>
                <div class="flex-fill d-flex align-items-end" style="height:100%;min-width:2px" title="<?= e(t(':h h after start: :o opened, :c clicked', ['h' => $p['h'], 'o' => $p['opens'], 'c' => $p['clicks']])) ?>">
                    <div class="w-100 rounded-top" style="height:<?= $p['opens'] > 0 ? max(2, (int) round($p['opens'] / $tmax * 100)) : 0 ?>%;background:var(--bs-primary,#0d6efd)"></div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($first !== null): ?><div class="form-text mt-2"><?= e(t(':n% of opens came in the first hour.', ['n' => $first])) ?></div><?php endif; ?>
    </div></div>
<?php endif; ?>

<?php if (!empty($ab)): ?>
<div class="card mb-3"><div class="card-header fw-semibold"><?= e(t('A/B test: which subject works better?')) ?></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th><?= e(t('Subject')) ?></th><th class="text-end"><?= e(t('Sent')) ?></th><th class="text-end"><?= e(t('Opened')) ?></th><th class="text-end"><?= e(t('Clicked')) ?></th></tr></thead>
        <tbody>
        <?php foreach (['a' => $c['subject'], 'b' => $c['subject_b']] as $v => $subj): $x = $ab[$v]; ?>
            <tr class="<?= $ab['leader'] === $v ? 'table-success' : '' ?>">
                <td><span class="badge text-bg-secondary me-1"><?= strtoupper($v) ?></span><?= e($subj) ?><?= $ab['leader'] === $v ? ' <span class="badge text-bg-success">' . e(t('Ahead')) . '</span>' : '' ?></td>
                <td class="text-end"><?= number_format($x['sent']) ?></td>
                <td class="text-end"><?= number_format($x['opened']) ?> <span class="text-body-secondary">(<?= number_format($x['open_rate'] * 100, 1) ?>%)</span></td>
                <td class="text-end"><?= number_format($x['clicked']) ?> <span class="text-body-secondary">(<?= number_format($x['click_rate'] * 100, 1) ?>%)</span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <div class="card-footer small"><?= e($ab['message']) ?> <span class="text-body-secondary"><?= e(t('Opens are counted from tracking images, which some mail apps load automatically or block, so treat small gaps with care.')) ?></span></div>
</div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header fw-semibold"><?= e(t('Details')) ?></div><div class="card-body small">
        <dl class="row mb-0">
            <dt class="col-4"><?= e(t('Groups')) ?></dt><dd class="col-8"><?php foreach ($groups as $g): ?><span class="badge border text-body me-1"><?= e($g['name']) ?></span><?php endforeach; ?></dd>
            <?php if (!empty($segment)): ?><dt class="col-4"><?= e(t('Segment')) ?></dt><dd class="col-8"><span class="badge text-bg-info"><?= e($segment['name']) ?></span></dd><?php endif; ?>
            <dt class="col-4"><?= e(t('Sent through')) ?></dt><dd class="col-8"><?= $acct ? e($acct['label'] . ' (' . $acct['from_email'] . ')') : '<span class="text-danger">' . e(t('account deleted')) . '</span>' ?></dd>
            <?php if (!empty($attachments)): ?>
                <dt class="col-4"><?= e(t('Attachments')) ?></dt><dd class="col-8"><?php foreach ($attachments as $a): ?><div><i class="bi bi-paperclip"></i> <?= e($a['original_name']) ?> <span class="text-body-secondary">(<?= e(\App\Services\AttachmentRules::humanSize((int) $a['size_bytes'])) ?>)</span></div><?php endforeach; ?></dd>
            <?php endif; ?>
            <dt class="col-4"><?= e(t('Speed')) ?></dt><dd class="col-8"><?= e(t(':batch per run, :delay s apart', ['batch' => (int) $c['batch_size'], 'delay' => (int) $c['delay_seconds']])) ?></dd>
            <dt class="col-4"><?= e(t('Tracking')) ?></dt><dd class="col-8"><?= e(t('Opens :a, clicks :b', ['a' => t((int) $c['track_opens'] ? 'on' : 'off'), 'b' => t((int) $c['track_clicks'] ? 'on' : 'off')])) ?></dd>
            <dt class="col-4"><?= e(t('Repeat')) ?></dt><dd class="col-8"><?= $c['repeat_until'] ? e(t(':rule until :date', ['rule' => (string) $c['repeat_rule'], 'date' => human_date($c['repeat_until'], $tz, 'd M Y')])) : e($c['repeat_rule']) ?></dd>
            <dt class="col-4"><?= e(t('Started')) ?></dt><dd class="col-8"><?= e(human_date($c['started_at'], $tz)) ?></dd>
            <dt class="col-4"><?= e(t('Finished')) ?></dt><dd class="col-8"><?= e(human_date($c['completed_at'], $tz)) ?></dd>
        </dl>
    </div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header fw-semibold"><?= e(t('Send a test')) ?></div><div class="card-body">
        <form method="post" action="<?= e(url("campaigns/$id/test")) ?>" class="d-flex gap-2">
            <?= csrf_field() ?>
            <input class="form-control" type="email" name="to" placeholder="<?= e((string) (auth_user()['email'] ?? '')) ?>" maxlength="190">
            <button class="btn btn-outline-primary text-nowrap"><?= e(t('Send test')) ?></button>
        </form>
        <div class="form-text"><?= e(t('Goes through the real sending account. Leave empty to send to yourself.')) ?></div>
        <?php if ($links): ?>
            <h2 class="h6 mt-3"><?= e(t('Link clicks')) ?></h2>
            <ul class="list-unstyled small mb-0">
                <?php foreach ($links as $l): ?><li class="d-flex justify-content-between gap-2"><span class="text-truncate"><?= e($l['url']) ?></span><span class="badge text-bg-light border"><?= number_format((int) $l['click_total']) ?></span></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div></div></div>
</div>

<?php if ($total > 0): ?>
<div class="card">
    <div class="card-header">
        <ul class="nav nav-pills flex-wrap gap-1">
            <?php foreach ($filters as $k => $label): ?>
                <li class="nav-item"><a class="nav-link py-0 px-2 <?= $filter === $k ? 'active' : '' ?>" href="<?= e(url("campaigns/$id" . ($k !== '' ? '?r=' . $k : ''))) ?>"><?= e($label) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th><?= e(t('Email')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Sent')) ?></th><th class="text-end"><?= e(t('Opens')) ?></th><th class="text-end"><?= e(t('Clicks')) ?></th><th><?= e(t('Note')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($recipients as $r): ?>
            <tr>
                <td><?= e($r['email']) ?></td>
                <td><?= status_badge($r['status']) ?><?= $r['unsubscribed_at'] ? ' <span class="badge text-bg-light border">' . e(t('Unsubscribed')) . '</span>' : '' ?></td>
                <td class="small"><?= e(human_date($r['sent_at'], $tz)) ?></td>
                <td class="text-end"><?= (int) $r['open_count'] ?></td>
                <td class="text-end"><?= (int) $r['click_count'] ?></td>
                <td class="small text-body-secondary"><?= e((string) $r['error_message']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$recipients): ?><tr><td colspan="6" class="text-center text-body-secondary py-4"><?= e(t('No recipients match this filter.')) ?></td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php if ($pages > 1): ?><div class="card-footer"><?php $path = 'campaigns/' . $id; $query = $filter !== '' ? ['r' => $filter] : []; require __DIR__ . '/../partials/pagination.php'; ?></div><?php endif; ?>
</div>
<?php endif; ?>
