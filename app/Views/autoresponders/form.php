<?php /** @var array $a @var ?int $id @var array $steps @var array $stats @var ?array $progress @var array $groups @var array $smtp @var array $templates */
use App\Services\AutoresponderRules as R;
$v = fn(string $k, string $d = '') => e((string) ($a[$k] ?? $d));
$active = array_key_exists('is_active', $a) ? (int) $a['is_active'] === 1 : true;
$smtpSel = (int) ($a['smtp_account_id'] ?? 0);
if ($smtpSel === 0) { foreach ($smtp as $s) { if ((int) $s['is_default'] === 1) { $smtpSel = (int) $s['id']; } } }
if (!$steps) { $steps = [['template_id' => 0, 'delay_hours' => 0, 'campaign_id' => null]]; }
$row = function (int $n, int $tid, string $delay, string $summary) use ($templates): string {
    ob_start(); ?>
    <div class="border rounded p-3 mb-2" data-step>
        <div class="row g-2 align-items-end">
            <div class="col-12 d-flex justify-content-between"><strong>Email <span data-step-n><?= $n ?></span></strong>
                <button type="button" class="btn btn-sm btn-outline-danger" data-step-remove aria-label="Remove this email"><i class="bi bi-x-lg"></i></button></div>
            <div class="col-md-7"><label class="form-label small mb-1">Template</label>
                <select class="form-select" name="step_template[]">
                    <option value="">— choose a template —</option>
                    <?php foreach ($templates as $t): ?><option value="<?= (int) $t['id'] ?>" <?= $tid === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-md-5"><label class="form-label small mb-1" data-step-wait-label><?= $n === 1 ? 'Send after joining (hours)' : 'Send after the previous email (hours)' ?></label>
                <input class="form-control" type="number" name="step_delay[]" min="0" max="<?= R::MAX_DELAY_HOURS ?>" value="<?= e($delay) ?>"></div>
            <?php if ($summary !== ''): ?><div class="col-12 small text-body-secondary"><?= $summary ?></div><?php endif; ?>
        </div>
    </div>
    <?php return (string) ob_get_clean();
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= $id ? 'Edit autoresponder' : 'New autoresponder' ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('autoresponders')) ?>"><i class="bi bi-arrow-left"></i> All autoresponders</a>
</div>
<?php if (!$templates): ?><div class="alert alert-warning">You need at least one <a class="alert-link" href="<?= e(url('templates/create')) ?>">template</a> for each email in the sequence.</div><?php endif; ?>
<?php if (!$smtp): ?><div class="alert alert-warning">You need a sending account first. <a class="alert-link" href="<?= e(url('settings/smtp/create')) ?>">Add one in Settings</a>.</div><?php endif; ?>

<?php if ($progress !== null): ?>
<div class="row g-3 mb-3">
    <div class="col-4"><div class="stat"><div class="stat-n"><?= number_format($progress['active']) ?></div><div class="stat-l">In progress</div></div></div>
    <div class="col-4"><div class="stat"><div class="stat-n"><?= number_format($progress['completed']) ?></div><div class="stat-l">Finished the series</div></div></div>
    <div class="col-4"><div class="stat"><div class="stat-n"><?= number_format($progress['stopped']) ?></div><div class="stat-l">Stopped (unsubscribed/bounced)</div></div></div>
</div>
<?php endif; ?>

<form method="post" action="<?= e(url($id ? 'autoresponders/' . (int) $id : 'autoresponders')) ?>">
    <?= csrf_field() ?>
    <div class="card mb-3"><div class="card-header fw-semibold">1. Who and how</div><div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" value="<?= $v('name') ?>" required maxlength="150"></div>
        <div class="col-md-6"><label class="form-label" for="trigger_group_id">Starts when someone joins this group</label>
            <select class="form-select" id="trigger_group_id" name="trigger_group_id" required><option value="">— choose a group —</option>
                <?php foreach ($groups as $g): ?><option value="<?= (int) $g['id'] ?>" <?= (int) ($a['trigger_group_id'] ?? 0) === (int) $g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select>
            <div class="form-text">Works for every way of joining: sign-up forms, imports, or adding by hand. People with a pending (unconfirmed) subscription start after they confirm.</div></div>
        <div class="col-md-6"><label class="form-label" for="smtp_account_id">Send through</label>
            <select class="form-select" id="smtp_account_id" name="smtp_account_id" required>
                <?php foreach ($smtp as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $smtpSel === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['label']) ?> — <?= e($s['from_email']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6 d-flex flex-column justify-content-end gap-2">
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $active ? 'checked' : '' ?>><label class="form-check-label" for="is_active">Turned on</label></div>
            <?php if (!$id): ?><div class="form-check"><input class="form-check-input" type="checkbox" id="include_existing" name="include_existing" value="1" <?= !empty($a['include_existing']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="include_existing">Also start it for people already in the group</label></div>
                <div class="form-text mt-0">Leave unticked to only welcome people who join from now on.</div>
            <?php else: ?><div class="form-text">Who was included at the start can no longer be changed.</div><?php endif; ?></div>
    </div></div>

    <div class="card mb-3"><div class="card-header fw-semibold">2. The emails</div><div class="card-body" data-steps data-max="<?= R::MAX_STEPS ?>">
        <div data-step-list>
        <?php foreach ($steps as $i => $s):
            $summary = '';
            if (!empty($s['campaign_id']) && isset($stats[(int) $s['campaign_id']])) {
                $st = $stats[(int) $s['campaign_id']];
                $summary = number_format((int) $st['sent']) . ' sent · ' . number_format((int) $st['opened']) . ' opened · ' . number_format((int) $st['clicked']) . ' clicked'
                    . ' · <a href="' . e(url('campaigns/' . (int) $s['campaign_id'])) . '">full report</a>';
            }
            echo $row($i + 1, (int) $s['template_id'], (string) $s['delay_hours'], $summary);
        endforeach; ?>
        </div>
        <template data-step-template><?= $row(0, 0, '24', '') ?></template>
        <button type="button" class="btn btn-outline-primary btn-sm" data-step-add><i class="bi bi-plus-lg"></i> Add another email</button>
        <div class="form-text mt-2">Waiting times are in hours (24 = 1 day, 168 = 1 week). The wait for each email counts from the previous one. Each email contains the usual unsubscribe link; anyone who unsubscribes leaves the series.
            Changes to a template are used for emails sent from then on.</div>
    </div></div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" <?= ($templates && $smtp) ? '' : 'disabled' ?>>Save</button>
        <?php if ($id): ?><button class="btn btn-outline-danger ms-auto" formaction="<?= e(url('autoresponders/' . (int) $id . '/delete')) ?>" formnovalidate
            data-confirm-click="Delete this autoresponder? People in the middle of the series will not get the remaining emails.">Delete</button><?php endif; ?>
    </div>
</form>
