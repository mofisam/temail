<?php /** @var ?array $c @var array $attachments @var int $copyFrom @var array $groups @var array $smtp @var array $templates @var array $selected @var string $tz @var string $localTime @var string $untilDate */
$editing = $c !== null && isset($c['id']);
$v = fn(string $k, string $d = '') => old($k, (string) ($c[$k] ?? $d));
$mode = old('mode', ($editing && $c['status'] === 'scheduled') || (!$editing && !empty($c['scheduled_at'])) ? 'later' : 'draft');
$smtpSel = (int) old('smtp_account_id', (string) ($c['smtp_account_id'] ?? 0));
if ($smtpSel === 0) { foreach ($smtp as $a) { if ((int) $a['is_default'] === 1) { $smtpSel = (int) $a['id']; } } }
$repeat = old('repeat_rule', (string) ($c['repeat_rule'] ?? 'none'));
$trackO = $c === null || !array_key_exists('track_opens', $c) ? true : (int) $c['track_opens'] === 1;
$trackC = $c === null || !array_key_exists('track_clicks', $c) ? true : (int) $c['track_clicks'] === 1;
$htmlValue = $v('html_body');
$textValue = $v('text_body');
?>
<div class="cp-wrap">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e($editing ? t('Edit campaign') : t('New campaign')) ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('campaigns')) ?>"><i class="bi bi-arrow-left"></i> <?= e(t('All campaigns')) ?></a>
</div>

<?php if (!$smtp): ?>
    <div class="alert alert-warning"><?= th('You have no sending account yet. :link before you can send.', ['link' => '<a class="alert-link" href="' . e(url('settings/smtp/create')) . '">' . e(t('Add one in Settings')) . '</a>']) ?></div>
<?php endif; ?>
<?php if (!$groups): ?>
    <div class="alert alert-warning"><?= th('You have no groups yet. :link and add contacts first.', ['link' => '<a class="alert-link" href="' . e(url('groups')) . '">' . e(t('Create a group')) . '</a>']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url($editing ? 'campaigns/' . (int) $c['id'] : 'campaigns')) ?>" enctype="multipart/form-data" data-cp-form
      data-up-to="<?= e(t('Up to :n subscribed contact(s)', ['n' => ':n'])) ?>" data-no-subject="<?= e(t('No subject yet')) ?>"
      data-mode-draft="<?= e(t('Save as draft')) ?>" data-mode-now="<?= e(t('Send as soon as possible')) ?>" data-mode-later="<?= e(t('Schedule for later')) ?>">
    <?= csrf_field() ?>

    <div class="card mb-3">
        <div class="cp-row cp-row-head">
            <span class="cp-row-icon"><i class="bi bi-envelope-paper"></i></span>
            <div class="cp-row-text"><div class="cp-row-title" data-sum="name">—</div><div class="cp-row-sum" data-sum="subject">—</div></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-toggle="#cp-details" aria-expanded="false" aria-controls="cp-details"><i class="bi bi-pencil"></i> <?= e(t('Edit details')) ?></button>
        </div>
        <div class="cp-details" id="cp-details" data-collapsible hidden><div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="name"><?= e(t('Campaign name')) ?> <span class="text-body-secondary small"><?= e(t('(only you see this)')) ?></span></label>
                <input class="form-control" id="name" name="name" value="<?= $v('name') ?>" required maxlength="150"></div>
            <div class="col-md-6"><label class="form-label" for="template_id"><?= e(t('Start from a template')) ?></label>
                <select class="form-select" id="template_id" name="template_id" data-template-picker data-current="<?= e((string) ($c['template_id'] ?? '')) ?>">
                    <option value=""><?= e(t('— none —')) ?></option>
                    <?php foreach ($templates as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= (int) old('template_id', (string) ($c['template_id'] ?? 0)) === (int) $t['id'] ? 'selected' : '' ?>
                            data-subject="<?= e($t['subject']) ?>" data-html="<?= e($t['html_body']) ?>" data-text="<?= e((string) $t['text_body']) ?>"><?= e($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text"><?= e(t('Copies the template into this campaign. Later edits to the template do not change it.')) ?></div></div>
            <div class="col-12"><label class="form-label" for="subject"><?= e(t('Subject line')) ?></label>
                <input class="form-control" id="subject" name="subject" value="<?= $v('subject') ?>" required maxlength="255"></div>
        </div></div>
        <div class="cp-chips-row" data-cp-chips>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#cp-modal-ab"><i class="bi bi-shuffle"></i> <?= e(t('A/B subject test')) ?> <span class="badge text-bg-primary" data-ab-badge <?= $v('subject_b') === '' ? 'hidden' : '' ?>><i class="bi bi-check-lg"></i></span></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#cp-modal-files"><i class="bi bi-paperclip"></i> <?= e(t('Attachments')) ?> <span class="badge text-bg-primary" data-file-badge data-existing="<?= count($attachments) ?>" <?= $attachments ? '' : 'hidden' ?>><?= count($attachments) ?></span></button>
        </div>
    </div>

    <div class="card mb-3"><div class="card-body">
        <?php require __DIR__ . '/../partials/editor.php'; ?>
    </div></div>

    <div class="card cp-rows mb-3">
        <div class="cp-row">
            <span class="cp-row-icon"><i class="bi bi-people"></i></span>
            <div class="cp-row-text"><div class="cp-row-title"><?= e(trim(substr(t('2. Who receives it'), 2))) ?></div><div class="cp-row-sum"><span data-sum="count">—</span> <span class="text-body-secondary" data-sum="groups"></span></div></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#cp-modal-who"><?= e(t('Change')) ?></button>
        </div>
        <div class="cp-row">
            <span class="cp-row-icon"><i class="bi bi-send"></i></span>
            <div class="cp-row-text"><div class="cp-row-title"><?= e(trim(substr(t('3. Sending'), 2))) ?></div><div class="cp-row-sum"><span data-sum="smtp">—</span> · <span data-speed-summary data-fmt="<?= e(t(':batch emails per run, :delay s pause between emails')) ?>"></span></div></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#cp-modal-send"><?= e(t('Change')) ?></button>
        </div>
        <div class="cp-row">
            <span class="cp-row-icon"><i class="bi bi-clock"></i></span>
            <div class="cp-row-text"><div class="cp-row-title"><?= e(trim(substr(t('4. When'), 2))) ?></div><div class="cp-row-sum"><span data-sum="when">—</span></div></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#cp-modal-when"><?= e(t('Change')) ?></button>
        </div>
    </div>

    <div class="cp-actionbar d-flex align-items-center gap-2">
        <button class="btn btn-primary" type="submit" data-sum="button"><?= e(t('Save')) ?></button>
        <a class="btn btn-outline-secondary" href="<?= e(url($editing ? 'campaigns/' . (int) $c['id'] : 'campaigns')) ?>"><?= e(t('Cancel')) ?></a>
    </div>

    <div class="modal fade" id="cp-modal-ab" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title h5"><?= e(t('A/B subject test')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('Close')) ?>"></button></div>
        <div class="modal-body"><label class="form-label" for="subject_b"><?= e(t('Subject B')) ?> <span class="text-body-secondary small"><?= e(t('(optional: A/B test)')) ?></span></label>
            <input class="form-control" id="subject_b" name="subject_b" value="<?= $v('subject_b') ?>" maxlength="255">
            <div class="form-text"><?= e(t('Fill this in to test two subject lines. Half your contacts, chosen at random, get the first subject and half get this one. The campaign page then shows which got more opens.')) ?></div></div>
        <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal"><?= e(t('Done')) ?></button></div>
    </div></div></div>
    <div class="modal fade" id="cp-modal-files" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title h5"><i class="bi bi-paperclip"></i> <?= e(t('Attachments')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('Close')) ?>"></button></div>
        <div class="modal-body">
            <label class="form-label" for="attachments"><?= e(t('Attachments')) ?> <span class="text-body-secondary small"><?= e(t('(optional, the same files go to everyone)')) ?></span></label>
            <?php foreach ($attachments as $a): ?>
                <div class="form-check small">
                    <?php if ($editing): ?>
                        <input class="form-check-input" type="checkbox" name="remove_attachments[]" value="<?= (int) $a['id'] ?>" id="rm<?= (int) $a['id'] ?>">
                        <label class="form-check-label" for="rm<?= (int) $a['id'] ?>"><?= e($a['original_name']) ?> (<?= e(\App\Services\AttachmentRules::humanSize((int) $a['size_bytes'])) ?>) <span class="text-body-secondary"><?= e(t('tick to remove')) ?></span></label>
                    <?php else: ?>
                        <?= e($a['original_name']) ?> (<?= e(\App\Services\AttachmentRules::humanSize((int) $a['size_bytes'])) ?>)
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if (!$editing && $copyFrom > 0 && $attachments): ?>
                <div class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="copy_attachments_from" value="<?= (int) $copyFrom ?>" id="copyatt" checked>
                    <label class="form-check-label" for="copyatt"><?= e(t('Copy the files above from the original campaign')) ?></label></div>
            <?php endif; ?>
            <input class="form-control mt-1" type="file" id="attachments" name="attachments[]" multiple>
            <div class="form-text"><?= e(t('Up to :files files, :each each, :total in total. Attachments make every email bigger and can hurt delivery to large lists; for big files, put a download link in the message instead.', ['files' => \App\Services\AttachmentRules::MAX_FILES, 'each' => \App\Services\AttachmentRules::humanSize(\App\Services\AttachmentRules::MAX_FILE_BYTES), 'total' => \App\Services\AttachmentRules::humanSize(\App\Services\AttachmentRules::MAX_TOTAL_BYTES)])) ?></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal"><?= e(t('Done')) ?></button></div>
    </div></div></div>
    <div class="modal fade" id="cp-modal-who" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title h5"><?= e(trim(substr(t('2. Who receives it'), 2))) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('Close')) ?>"></button></div>
        <div class="modal-body">
        <?php if ($groups): ?>
        <div class="row g-2 cp-groups">
            <?php foreach ($groups as $g): ?>
                <div class="col-md-6 col-xl-4">
                    <label class="border rounded p-2 d-flex gap-2 align-items-start w-100">
                        <input class="form-check-input mt-1" type="checkbox" name="groups[]" value="<?= (int) $g['id'] ?>" data-sub="<?= (int) $g['subscribed'] ?>" <?= in_array((int) $g['id'], $selected, true) ? 'checked' : '' ?>>
                        <span><span class="fw-semibold"><?= e($g['name']) ?></span><br><span class="small text-body-secondary"><?= e(t(':sub subscribed of :total', ['sub' => number_format((int) $g['subscribed']), 'total' => number_format((int) $g['total'])])) ?></span></span>
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (!empty($segments)): $segSel = (int) old('segment_id', (string) ($c['segment_id'] ?? 0)); ?>
        <div class="mt-3"><label class="form-label" for="segment_id"><?= e(t('Only contacts matching a segment (optional)')) ?></label>
            <select class="form-select" id="segment_id" name="segment_id">
                <option value="0"><?= e(t('Everyone in the chosen groups')) ?></option>
                <?php foreach ($segments as $sg): ?><option value="<?= (int) $sg['id'] ?>" <?= $segSel === (int) $sg['id'] ? 'selected' : '' ?>><?= e($sg['name']) ?></option><?php endforeach; ?>
            </select>
            <div class="form-text"><a href="<?= e(url('segments')) ?>"><?= e(t('Manage segments')) ?></a></div></div>
        <?php endif; ?>
        <div class="form-text mt-2"><?= e(t('Unsubscribed, bounced and suppressed addresses are skipped automatically, and a contact in two groups only gets one email.')) ?></div>
        <?php else: ?><span class="text-body-secondary"><?= e(t('No groups available.')) ?></span><?php endif; ?>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal"><?= e(t('Done')) ?></button></div>
    </div></div></div>
    <div class="modal fade" id="cp-modal-send" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title h5"><?= e(trim(substr(t('3. Sending'), 2))) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('Close')) ?>"></button></div>
        <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label" for="smtp_account_id"><?= e(t('Send through')) ?></label>
            <select class="form-select" id="smtp_account_id" name="smtp_account_id" required>
                <?php foreach ($smtp as $a): ?>
                    <option value="<?= (int) $a['id'] ?>" <?= $smtpSel === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['label']) ?> — <?= e($a['from_email']) ?></option>
                <?php endforeach; ?>
            </select></div>
            <div class="col-12"><label class="form-label mb-0"><?= e(t('Sending speed')) ?></label></div>
        <div class="col-6"><label class="form-label" for="batch_size"><?= e(t('Emails per cron run')) ?></label>
            <input class="form-control" type="number" id="batch_size" name="batch_size" min="1" max="500" value="<?= $v('batch_size', '50') ?>" required></div>
        <div class="col-6"><label class="form-label" for="delay_seconds"><?= e(t('Pause between emails (s)')) ?></label>
            <input class="form-control" type="number" id="delay_seconds" name="delay_seconds" min="0" max="60" value="<?= $v('delay_seconds', '1') ?>" required></div>
        <div class="col-12 d-flex flex-wrap gap-4">
            <div class="form-check"><input class="form-check-input" type="checkbox" id="track_opens" name="track_opens" value="1" <?= $trackO ? 'checked' : '' ?>><label class="form-check-label" for="track_opens"><?= e(t('Track opens')) ?></label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" id="track_clicks" name="track_clicks" value="1" <?= $trackC ? 'checked' : '' ?>><label class="form-check-label" for="track_clicks"><?= e(t('Track link clicks')) ?></label></div>
        </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal"><?= e(t('Done')) ?></button></div>
    </div></div></div>
    <div class="modal fade" id="cp-modal-when" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title h5"><?= e(trim(substr(t('4. When'), 2))) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('Close')) ?>"></button></div>
        <div class="modal-body">
        <div class="cp-modes mb-3" data-schedule-mode="#when-later">
            <label class="cp-mode" for="m-draft"><input class="form-check-input mt-1" type="radio" name="mode" id="m-draft" value="draft" <?= $mode === 'draft' ? 'checked' : '' ?>><span class="fw-semibold"><i class="bi bi-file-earmark"></i> <?= e(t('Save as draft')) ?></span></label>
            <label class="cp-mode" for="m-now"><input class="form-check-input mt-1" type="radio" name="mode" id="m-now" value="now" <?= $mode === 'now' ? 'checked' : '' ?>><span class="fw-semibold"><i class="bi bi-lightning-charge"></i> <?= e(t('Send as soon as possible')) ?></span></label>
            <label class="cp-mode" for="m-later"><input class="form-check-input mt-1" type="radio" name="mode" id="m-later" value="later" <?= $mode === 'later' ? 'checked' : '' ?>><span class="fw-semibold"><i class="bi bi-calendar-event"></i> <?= e(t('Schedule for later')) ?></span></label>
        </div>
        <div id="when-later" class="row g-3">
            <div class="col-md-4"><label class="form-label" for="scheduled_local"><?= e(t('Date and time')) ?> <span class="text-body-secondary small">(<?= e($tz) ?>)</span></label>
                <input class="form-control" type="datetime-local" id="scheduled_local" name="scheduled_local" value="<?= old('scheduled_local', $localTime) ?>"></div>
            <div class="col-md-4"><label class="form-label" for="repeat_rule"><?= e(t('Repeat')) ?></label>
                <select class="form-select" id="repeat_rule" name="repeat_rule">
                    <?php foreach (['none' => t('Do not repeat'), 'daily' => t('Every day'), 'weekly' => t('Every week'), 'monthly' => t('Every month')] as $k => $l): ?>
                        <option value="<?= $k ?>" <?= $repeat === $k ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="col-md-4"><label class="form-label" for="repeat_until"><?= e(t('Repeat until (optional)')) ?></label>
                <input class="form-control" type="date" id="repeat_until" name="repeat_until" value="<?= old('repeat_until', $untilDate) ?>"></div>
            <div class="col-12 form-text"><?= e(t('Each repeat is a fresh send to whoever is subscribed at that time. Sending happens when cron runs, so the real send time can be a minute or so later.')) ?></div>
        </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal"><?= e(t('Done')) ?></button></div>
    </div></div></div>
</form>
</div>
