<?php /** @var array $m @var array $topics @var bool $mailReady */ ?>
<a class="small" href="<?= e(url('admin/messages')) ?>">&larr; <?= e(t('All messages')) ?></a>
<h1 class="h4 my-3"><?= e(t('Message from :name', ['name' => $m['name']])) ?></h1>
<div class="card mb-3"><div class="card-body">
    <dl class="row mb-3 small">
        <dt class="col-sm-2"><?= e(t('Email')) ?></dt><dd class="col-sm-10"><?= e($m['email']) ?></dd>
        <dt class="col-sm-2"><?= e(t('About')) ?></dt><dd class="col-sm-10"><?= e($topics[$m['topic']] ?? 'Other') ?></dd>
        <dt class="col-sm-2"><?= e(t('Received')) ?></dt><dd class="col-sm-10"><?= e(human_date($m['created_at'], user_tz())) ?><?= $m['lang'] ? ' · ' . e(t('language :code', ['code' => $m['lang']])) : '' ?></dd>
        <dt class="col-sm-2"><?= e(t('From')) ?></dt><dd class="col-sm-10 text-body-secondary"><?= e($m['ip_address'] ?? '') ?></dd>
    </dl>
    <div style="white-space:pre-wrap"><?= e($m['message']) ?></div>
</div></div>
<?php if ($m['reply']): ?>
<div class="card mb-3 border-success"><div class="card-body">
    <div class="small text-body-secondary mb-2"><?= e(t('Answered by :who on :when', ['who' => $m['replied_by_name'] ?? '', 'when' => human_date($m['replied_at'], user_tz())])) ?></div>
    <div style="white-space:pre-wrap"><?= e($m['reply']) ?></div>
</div></div>
<?php endif; ?>
<form method="post" action="<?= e(url('admin/messages/' . (int) $m['id'] . '/reply')) ?>" class="card mb-3"><div class="card-body">
    <?= csrf_field() ?>
    <label class="form-label" for="reply"><?= $m['reply'] ? t('Send another reply') : t('Reply by email') ?></label>
    <textarea class="form-control mb-2" id="reply" name="reply" rows="6" required><?= old('reply') ?></textarea>
    <?php if (!$mailReady): ?><div class="alert alert-warning small"><?= e(t('Outgoing mail is not set up (MAIL_* in .env), so replies cannot be sent from here.')) ?></div><?php endif; ?>
    <button class="btn btn-primary" type="submit"><?= e(t('Send reply')) ?></button>
</div></form>
<form method="post" action="<?= e(url('admin/messages/' . (int) $m['id'] . '/status')) ?>">
    <?= csrf_field() ?>
    <?php if ($m['status'] === 'closed'): ?><input type="hidden" name="status" value="new"><button class="btn btn-outline-secondary btn-sm"><?= e(t('Reopen')) ?></button>
    <?php else: ?><input type="hidden" name="status" value="closed"><button class="btn btn-outline-secondary btn-sm"><?= e(t('Close without replying')) ?></button><?php endif; ?>
</form>
