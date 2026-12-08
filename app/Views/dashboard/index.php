<?php
/** @var array $user @var array $lic */
$first = explode(' ', trim((string) $user['name']))[0];
$hour = (int) (new DateTimeImmutable('now', new DateTimeZone(user_tz())))->format('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$pct = static fn(int $part, int $whole): string => $whole > 0 ? number_format($part / $whole * 100, $part / $whole * 100 < 10 ? 1 : 0) . '%' : '—';
?>
<div class="dash-head">
    <div>
        <h1><?= e($greet) ?>, <?= e($first) ?></h1>
        <p><?= $lic['admin'] ? 'Here is how the platform is doing.' : 'Here is how your sending has gone over the last 30 days.' ?></p>
    </div>
    <?php if (!$lic['admin']): ?>
        <div class="dash-actions">
            <a class="btn btn-outline-secondary" href="<?= e(url('contacts')) ?>"><i class="bi bi-person-plus"></i> Add contacts</a>
            <a class="btn btn-outline-secondary" href="<?= e(url('templates')) ?>"><i class="bi bi-file-earmark-richtext"></i> Templates</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($lic['admin']): ?>
    <div class="kpis">
        <div class="kpi"><span class="v"><?= (int) $userCount ?></span><span class="k">Users</span></div>
        <a class="kpi" href="<?= e(url('admin/tokens')) ?>"><span class="v"><?= (int) $tokenCounts['active'] ?></span><span class="k">Active tokens</span></a>
        <a class="kpi" href="<?= e(url('admin/tokens')) ?>"><span class="v"><?= (int) $tokenCounts['unused'] ?></span><span class="k">Unused tokens</span><span class="sub">Ready to sell</span></a>
        <div class="kpi <?= ((int) $tokenCounts['suspended'] + (int) $tokenCounts['revoked']) > 0 ? 'attn' : '' ?>"><span class="v"><?= (int) $tokenCounts['suspended'] + (int) $tokenCounts['revoked'] ?></span><span class="k">Suspended or revoked</span></div>
    </div>
    <div class="panel"><div class="panel-body">
        <h2 class="h6">Vendor tools</h2>
        <div class="dash-actions">
            <a class="btn btn-primary" href="<?= e(url('admin/tokens')) ?>"><i class="bi bi-key"></i> License tokens</a>
            <a class="btn btn-outline-secondary" href="<?= e(url('admin/installations')) ?>"><i class="bi bi-hdd-network"></i> Installations</a>
            <a class="btn btn-outline-secondary" href="<?= e(url('admin/plans')) ?>"><i class="bi bi-tags"></i> Plans</a>
        </div>
    </div></div>
<?php return; endif; ?>

<?php if ($lic['days_left'] !== null && $lic['days_left'] <= 30 && ($user['owner_id'] ?? null) === null): ?>
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Your license ends in <strong><?= (int) $lic['days_left'] ?> day<?= (int) $lic['days_left'] === 1 ? '' : 's' ?></strong>. Renew now and the days are added to your end date.</span>
        <a href="<?= e(url('license')) ?>" class="btn btn-sm btn-warning">Renew license</a>
    </div>
<?php endif; ?>

<?php if (!empty($onboarding) && $onboarding['done'] < $onboarding['total']): $ob = $onboarding; ?>
<div class="panel mb-3">
    <div class="panel-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 mb-0">Get started</h2>
            <span class="small text-body-secondary"><?= (int) $ob['done'] ?> of <?= (int) $ob['total'] ?> done</span>
        </div>
        <div class="progress mb-3" style="height:6px" role="progressbar" aria-label="Setup progress" aria-valuenow="<?= (int) $ob['done'] ?>" aria-valuemin="0" aria-valuemax="<?= (int) $ob['total'] ?>"><div class="progress-bar" style="width:<?= (int) floor($ob['done'] / $ob['total'] * 100) ?>%"></div></div>
        <ul class="list-unstyled mb-0 vstack gap-2">
        <?php foreach ($ob['steps'] as $s): $isNext = $ob['next'] && $ob['next']['key'] === $s['key']; ?>
            <li class="d-flex gap-2 align-items-start <?= $s['done'] ? 'text-body-secondary' : '' ?>">
                <i class="bi <?= $s['done'] ? 'bi-check-circle-fill text-success' : 'bi-circle' ?> mt-1"></i>
                <div class="flex-grow-1">
                    <?php if ($s['done']): ?><span class="text-decoration-line-through"><?= e($s['title']) ?></span>
                    <?php else: ?><a class="fw-semibold text-decoration-none" href="<?= e(url($s['path'])) ?>"><?= e($s['title']) ?></a>
                        <div class="small text-body-secondary"><?= e($s['hint']) ?></div><?php endif; ?>
                </div>
                <?php if ($isNext): ?><a class="btn btn-sm btn-primary" href="<?= e(url($s['path'])) ?>">Do this next</a><?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>

<?php
if (($user['owner_id'] ?? null) === null && isset($counts)):
    $warn = \App\Services\UsageWarnings::assess([
        ['emails', (int) $counts['sent'], (int) ($lic['plan']['max_emails_month'] ?? 0), 'Campaigns pause until next month or until you move to a bigger plan.'],
        ['contacts', (int) ($contactsTotal ?? $counts['contacts']), (int) ($lic['plan']['max_contacts'] ?? 0), 'You cannot add more contacts on this plan.'],
    ]);
    foreach ($warn as $w): ?>
    <div class="alert alert-<?= $w['level'] === 'full' ? 'danger' : 'warning' ?> d-flex flex-wrap justify-content-between align-items-center gap-2" role="alert">
        <span><?= e($w['text']) ?></span>
        <a href="<?= e($upgradeUrl ?? url('license')) ?>" class="btn btn-sm <?= $w['level'] === 'full' ? 'btn-danger' : 'btn-warning' ?>"><?= ($upgradeUrl ?? '') !== '' && str_ends_with((string) $upgradeUrl, 'license') ? 'See your plan' : 'Upgrade plan' ?></a>
    </div>
<?php endforeach; endif; ?>

<?php
$flow = $flow ?? ['attempted' => 0, 'delivered' => 0, 'opened' => 0, 'clicked' => 0, 'bounced' => 0, 'unsubscribed' => 0];
$daily = $daily ?? [];
$recent = $recent ?? [];
$upcoming = $upcoming ?? [];
$setup = $setup ?? ['smtp' => true, 'contacts' => true, 'templates' => true, 'campaign' => true];
$inboxUnread = $inboxUnread ?? 0;
$steps = [
    ['Sent', $flow['attempted'], null],
    ['Delivered', $flow['delivered'], $pct($flow['delivered'], $flow['attempted']) . ' of sent'],
    ['Opened', $flow['opened'], $pct($flow['opened'], $flow['delivered']) . ' of delivered'],
    ['Clicked', $flow['clicked'], $pct($flow['clicked'], $flow['delivered']) . ' of delivered'],
];
?>
<section class="flow" aria-label="Delivery in the last 30 days">
    <div class="flow-top">
        <h2>Delivery, last 30 days</h2>
        <span><?= number_format($flow['bounced']) ?> bounced · <?= number_format($flow['unsubscribed']) ?> unsubscribed</span>
    </div>
    <?php if ($flow['attempted'] === 0): ?>
        <p class="flow-empty">Nothing sent in the last 30 days. Send your first campaign and this bar will show where your emails end up.</p>
    <?php else: ?>
        <div class="flow-steps">
            <?php foreach ($steps as [$label, $n, $note]): ?>
                <div class="flow-step">
                    <div class="n"><?= number_format($n) ?></div>
                    <div class="l"><?= e($label) ?></div>
                    <div class="pct"><?= e($note ?? 'all attempts') ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="flow-bars" aria-hidden="true">
            <?php foreach ($steps as [$label, $n, $note]): $w = max(1, (int) round($n / max(1, $flow['attempted']) * 100)); ?>
                <div class="flow-bar-wrap"><div class="flow-bar" style="width: <?= $n > 0 ? $w : 0 ?>%"></div></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="kpis">
    <a class="kpi" href="<?= e(url('contacts')) ?>"><span class="v"><?= number_format($counts['contacts']) ?></span><span class="k">Subscribed contacts</span></a>
    <a class="kpi" href="<?= e(url('campaigns')) ?>"><span class="v"><?= number_format($counts['campaigns']) ?></span><span class="k">Campaigns</span><span class="sub"><?= number_format($counts['queued']) ?> scheduled or sending</span></a>
    <a class="kpi <?= $inboxUnread > 0 ? 'attn' : '' ?>" href="<?= e(url('inbox')) ?>"><span class="v"><?= (int) $inboxUnread ?></span><span class="k">Unread replies</span></a>
    <a class="kpi" href="<?= e(url('license')) ?>"><span class="v"><?= e($lic['plan']['name'] ?? '—') ?></span><span class="k">Plan</span><span class="sub"><?= $lic['days_left'] === null ? 'Lifetime license' : (int) $lic['days_left'] . ' days left' ?></span></a>
</div>

<div class="dash-grid">
    <div class="dash-col">
        <section class="panel">
            <div class="panel-head"><h2>Emails sent per day</h2><a class="panel-link" href="<?= e(url('reports')) ?>">Open reports</a></div>
            <div class="panel-body">
                <?php
                $max = max(1, $daily ? max($daily) : 1);
                $n = max(1, count($daily));
                $W = 600; $H = 150; $pad = 18; $bw = ($W / $n) * .62;
                ?>
                <?php if (!$daily || array_sum($daily) === 0): ?>
                    <div class="empty py-4"><i class="bi bi-bar-chart"></i><h3>No sends yet</h3><p class="mb-0">Daily volume appears here once a campaign starts sending.</p></div>
                <?php else: ?>
                    <svg class="spark" viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Emails sent per day over the last 14 days, highest day <?= (int) $max ?>" preserveAspectRatio="none">
                        <line class="grid" x1="0" x2="<?= $W ?>" y1="<?= $H - $pad ?>" y2="<?= $H - $pad ?>"/>
                        <?php $i = 0; foreach ($daily as $d => $v): $h = $v > 0 ? max(3, ($H - $pad - 14) * $v / $max) : 0; $x = $i * ($W / $n) + (($W / $n) - $bw) / 2; ?>
                            <rect class="bar" x="<?= round($x, 1) ?>" y="<?= round($H - $pad - $h, 1) ?>" width="<?= round($bw, 1) ?>" height="<?= round($h, 1) ?>" rx="3"><title><?= e(date('j M', strtotime($d))) ?>: <?= number_format($v) ?> sent</title></rect>
                            <?php if ($i % 3 === 0 || $i === $n - 1): ?><text class="axis" x="<?= round($x + $bw / 2, 1) ?>" y="<?= $H - 4 ?>" text-anchor="middle"><?= e(date('j M', strtotime($d))) ?></text><?php endif; ?>
                        <?php $i++; endforeach; ?>
                    </svg>
                <?php endif; ?>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Recent campaigns</h2><a class="panel-link" href="<?= e(url('campaigns')) ?>">View all</a></div>
            <?php if (!$recent): ?>
                <div class="empty"><i class="bi bi-send"></i><h3>No campaigns yet</h3><p>Write a message, pick who gets it, and send now or schedule it.</p><a class="btn btn-primary" href="<?= e(url('campaigns/create')) ?>">Create a campaign</a></div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Campaign</th><th>Status</th><th class="text-end">Sent</th><th class="text-end">Opened</th></tr></thead>
                        <tbody>
                        <?php foreach ($recent as $c): $tot = (int) $c['total_recipients']; ?>
                            <tr>
                                <td><a class="fw-medium text-decoration-none" href="<?= e(url('campaigns/' . $c['id'])) ?>"><?= e($c['name']) ?></a><div class="small text-body-secondary"><?= e($c['subject']) ?></div></td>
                                <td><?= status_badge((string) $c['status']) ?></td>
                                <td class="text-end"><?= number_format((int) $c['finished']) ?><span class="text-body-secondary"> / <?= number_format($tot) ?></span></td>
                                <td class="text-end"><?= $pct((int) $c['opened'], max(1, (int) $c['finished'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="dash-col">
        <?php if (!(($setup['smtp'] ?? false) && ($setup['contacts'] ?? false) && ($setup['templates'] ?? false) && ($setup['campaign'] ?? false))): ?>
        <section class="panel">
            <div class="panel-head"><h2>Get ready to send</h2></div>
            <ul class="list-plain checklist">
                <?php foreach ([
                    ['smtp', 'Connect a sending account', 'settings/smtp', 'Where your emails go out from'],
                    ['contacts', 'Add your contacts', 'contacts', 'Import a file or add them one by one'],
                    ['templates', 'Make a template', 'templates', 'Reuse your layout in every campaign'],
                    ['campaign', 'Send your first campaign', 'campaigns/create', 'Send now or schedule it'],
                ] as [$k, $label, $path, $hint]): $done = (bool) ($setup[$k] ?? false); ?>
                    <li class="<?= $done ? 'done' : '' ?>">
                        <span class="tick"><?= $done ? '<i class="bi bi-check-lg"></i>' : '' ?></span>
                        <span class="grow"><a href="<?= e(url($path)) ?>"><?= e($label) ?></a><small><?= e($hint) ?></small></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="panel-body border-top small text-body-secondary">Sending runs from a cron job. If emails stay queued, open the <a href="<?= e(url('settings/health')) ?>">setup check</a>.</div>
        </section>
        <?php endif; ?>

        <section class="panel">
            <div class="panel-head"><h2>Your plan this month</h2><a class="panel-link" href="<?= e(url('license')) ?>">License</a></div>
            <div class="panel-body">
                <?php
                $meters = [
                    ['Emails sent', (int) $counts['sent'], (int) ($lic['plan']['max_emails_month'] ?? 0)],
                    ['Contacts', (int) ($contactsTotal ?? $counts['contacts']), (int) ($lic['plan']['max_contacts'] ?? 0)],
                ];
                foreach ($meters as [$label, $used, $limit]):
                    $p = $limit > 0 ? min(100, (int) round($used / $limit * 100)) : 0;
                    $cls = $p >= 100 ? 'full' : ($p >= 80 ? 'warn' : '');
                ?>
                    <div class="meter-row">
                        <div class="top"><span><?= e($label) ?></span><span><?= number_format($used) ?><?= $limit > 0 ? ' of ' . number_format($limit) : ' (no limit)' ?></span></div>
                        <div class="meter <?= $cls ?>" role="progressbar" aria-label="<?= e($label) ?> used" aria-valuenow="<?= $p ?>" aria-valuemin="0" aria-valuemax="100"><span style="width: <?= $p ?>%"></span></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Scheduled next</h2></div>
            <?php if (!$upcoming): ?>
                <div class="empty py-4"><p class="mb-2">Nothing is scheduled.</p><a href="<?= e(url('campaigns/create')) ?>">Schedule a campaign</a></div>
            <?php else: ?>
                <ul class="list-plain">
                    <?php foreach ($upcoming as $u): ?>
                        <li><i class="bi bi-clock text-warning" aria-hidden="true"></i>
                            <span class="grow"><a href="<?= e(url('campaigns/' . $u['id'])) ?>"><?= e($u['name']) ?></a><small><?= e(human_date($u['scheduled_at'], user_tz())) ?></small></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>
