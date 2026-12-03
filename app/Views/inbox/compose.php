<?php /** @var array $c @var array $smtp */
$v = fn(string $k) => e((string) ($c[$k] ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><?= (int) $c['reply_to_id'] > 0 ? 'Reply' : 'New message' ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('inbox')) ?>"><i class="bi bi-arrow-left"></i> Inbox</a>
</div>
<?php if (!$smtp): ?>
    <div class="alert alert-warning">You need a sending account first. <a class="alert-link" href="<?= e(url('settings/smtp/create')) ?>">Add one in Settings</a>.</div>
<?php endif; ?>
<form method="post" action="<?= e(url('inbox/send')) ?>" class="card" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="reply_to_id" value="<?= (int) $c['reply_to_id'] ?>">
    <div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label" for="smtp_account_id">From</label>
            <select class="form-select" id="smtp_account_id" name="smtp_account_id" required>
                <?php foreach ($smtp as $a): ?>
                    <option value="<?= (int) $a['id'] ?>" <?= (int) ($c['smtp_account_id'] ?? 0) === (int) $a['id'] || (!(int) ($c['smtp_account_id'] ?? 0) && (int) $a['is_default'] === 1) ? 'selected' : '' ?>><?= e($a['from_name'] . ' <' . $a['from_email'] . '>') ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="col-md-6"><label class="form-label" for="to">To</label>
            <input class="form-control" type="email" id="to" name="to" value="<?= $v('to') ?>" required maxlength="190"></div>
        <div class="col-12"><label class="form-label" for="subject">Subject</label>
            <input class="form-control" id="subject" name="subject" value="<?= $v('subject') ?>" required maxlength="255"></div>
        <div class="col-12"><label class="form-label" for="body">Message</label>
            <textarea class="form-control" id="body" name="body" rows="14" required><?= $v('body') ?></textarea>
            <div class="form-text">One recipient per message. To email many people at once, use a campaign.</div></div>
        <div class="col-12"><label class="form-label" for="attachments"><i class="bi bi-paperclip"></i> Attachments <span class="text-body-secondary small">(optional)</span></label>
            <input class="form-control" type="file" id="attachments" name="attachments[]" multiple>
            <div class="form-text">Up to <?= \App\Services\AttachmentRules::MAX_FILES ?> files, <?= \App\Services\AttachmentRules::humanSize(\App\Services\AttachmentRules::MAX_FILE_BYTES) ?> each and <?= \App\Services\AttachmentRules::humanSize(\App\Services\AttachmentRules::MAX_TOTAL_BYTES) ?> together. Programs and scripts (.exe, .js …) are blocked by mail providers; use a .zip or a link.</div></div>
    </div>
    <div class="card-footer d-flex gap-2">
        <button class="btn btn-primary" <?= $smtp ? '' : 'disabled' ?>><i class="bi bi-send"></i> Send</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('inbox')) ?>">Cancel</a>
    </div>
</form>
