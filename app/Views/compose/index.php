<?php /** @var array $smtp @var string $tz @var string $localTime @var array $prefill @var array $recent */
$mode = old('mode', (string) ($prefill['mode'] ?? 'now'));
$track = old('track_opens', '') === '1';
$smtpSel = (int) old('smtp_account_id', (string) ($smtp[0]['id'] ?? 0));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Compose')) ?></h1>
</div>
<div class="row g-4">
<div class="col-lg-8">
<?php if (!$smtp): ?>
    <div class="alert alert-warning"><?= e(t('You need a sending account first.')) ?> <a href="<?= e(url('settings/smtp/create')) ?>"><?= e(t('Add one under Settings → Sending')) ?></a>.</div>
<?php endif; ?>
<form method="post" action="<?= e(url('compose')) ?>" enctype="multipart/form-data" class="card"><?= csrf_field() ?>
    <div class="card-body vstack gap-3">
        <div>
            <label class="form-label" for="to"><?= e(t('To')) ?></label>
            <textarea class="form-control" id="to" name="to" rows="2" required placeholder="ada@example.com, bob@example.com"><?= e(old('to', (string) ($prefill['to'] ?? ''))) ?></textarea>
            <div class="form-text"><?= e(t('One or a few people (up to 20), separated by commas, spaces or new lines. Each person gets their own copy and cannot see the others.')) ?></div>
        </div>
        <div>
            <label class="form-label" for="smtp_account_id"><?= e(t('Send from')) ?></label>
            <select class="form-select" id="smtp_account_id" name="smtp_account_id" required>
                <?php foreach ($smtp as $a): ?>
                    <option value="<?= (int) $a['id'] ?>" <?= $smtpSel === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['from_name'] . ' <' . $a['from_email'] . '>') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="subject"><?= e(t('Subject')) ?></label>
            <input class="form-control" id="subject" name="subject" maxlength="255" required value="<?= e(old('subject')) ?>">
        </div>
        <div>
            <label class="form-label" for="body"><?= e(t('Message')) ?></label>
            <textarea class="form-control" id="body" name="body" rows="10" required><?= e(old('body')) ?></textarea>
            <div class="form-text"><?= th('Plain text. Blank lines start a new paragraph and web addresses become links. You can use :tag when the person is in your contacts.', ['tag' => '<code>{{first_name}}</code>']) ?></div>
        </div>
        <div>
            <label class="form-label" for="attachments"><?= e(t('Attachments (optional)')) ?></label>
            <input class="form-control" type="file" id="attachments" name="attachments[]" multiple>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="track_opens" name="track_opens" value="1" <?= $track ? 'checked' : '' ?>>
            <label class="form-check-label" for="track_opens"><?= e(t('Tell me when it is opened')) ?></label>
        </div>
        <div>
            <div class="d-flex flex-wrap gap-3 mb-2" data-schedule-mode="#compose-later">
                <div class="form-check"><input class="form-check-input" type="radio" name="mode" id="c-now" value="now" <?= $mode !== 'later' ? 'checked' : '' ?>><label class="form-check-label" for="c-now"><?= e(t('Send now')) ?></label></div>
                <div class="form-check"><input class="form-check-input" type="radio" name="mode" id="c-later" value="later" <?= $mode === 'later' ? 'checked' : '' ?>><label class="form-check-label" for="c-later"><?= e(t('Schedule for later')) ?></label></div>
            </div>
            <div id="compose-later" class="row">
                <div class="col-md-6"><label class="form-label" for="scheduled_local"><?= e(t('Date and time')) ?> <span class="text-body-secondary small">(<?= e($tz) ?>)</span></label>
                    <input class="form-control" type="datetime-local" id="scheduled_local" name="scheduled_local" value="<?= e(old('scheduled_local', $localTime)) ?>"></div>
            </div>
        </div>
    </div>
    <div class="card-footer d-flex gap-2">
        <button class="btn btn-primary" type="submit" <?= $smtp ? '' : 'disabled' ?>><i class="bi bi-send"></i> <?= e(t('Send')) ?></button>
        <a class="btn btn-outline-secondary" href="<?= e(url('dashboard')) ?>"><?= e(t('Cancel')) ?></a>
    </div>
</form>
</div>

<div class="col-lg-4">
    <div class="card"><div class="card-header fw-semibold"><?= e(t('Recent messages')) ?></div>
    <?php if (!$recent): ?>
        <div class="card-body text-body-secondary small"><?= e(t('Messages you send from here show up in this list.')) ?></div>
    <?php else: ?>
        <ul class="list-group list-group-flush">
        <?php foreach ($recent as $r): ?>
            <li class="list-group-item d-flex justify-content-between gap-2">
                <div class="min-w-0">
                    <a class="text-decoration-none d-block text-truncate" style="max-width:15rem" href="<?= e(url('campaigns/' . (int) $r['id'])) ?>"><?= e($r['name']) ?></a>
                    <span class="small text-body-secondary"><?= e(human_date($r['started_at'] ?: $r['scheduled_at'], $tz)) ?></span>
                </div>
                <?= status_badge((string) $r['status']) ?>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    </div>
    <p class="small text-body-secondary mt-3"><?= th('Messages from Compose are personal: they have no unsubscribe footer. If someone has unsubscribed or bounced before, TEmailBox still skips them. To write to a whole group, use :link.', ['link' => '<a href="' . e(url('campaigns/create')) . '">' . e(t('a campaign')) . '</a>']) ?></p>
</div>
</div>
