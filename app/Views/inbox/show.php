<?php /** @var array $m @var array $attachments @var ?array $doc @var string $textHtml @var bool $images @var array $thread @var ?array $campaign */
$tz = user_tz();
$id = (int) $m['id'];
$self = 'inbox/' . $id;
$btn = fn(string $path, string $label, string $cls = 'btn-outline-secondary', string $extra = '') =>
    '<form method="post" action="' . e(url($path)) . '" class="d-inline">' . csrf_field() . '<input type="hidden" name="back" value="' . e($self) . '">' . $extra . '<button class="btn btn-sm ' . $cls . '">' . $label . '</button></form>';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('inbox?f=' . $m['folder'])) ?>"><i class="bi bi-arrow-left"></i> <?= e(t(ucfirst($m['folder']))) ?></a>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-sm btn-primary" href="<?= e(url('inbox/compose?reply=' . $id)) ?>"><i class="bi bi-reply"></i> <?= e(t('Reply')) ?></a>
        <?= $btn('inbox/' . $id . '/star', (int) $m['is_starred'] ? '<i class="bi bi-star-fill text-warning"></i> ' . e(t('Starred')) : '<i class="bi bi-star"></i> ' . e(t('Star'))) ?>
        <?= $btn('inbox/' . $id . '/unread', e(t('Mark unread'))) ?>
        <?php if ($m['folder'] !== 'archive'): ?><?= $btn('inbox/' . $id . '/move', e(t('Archive')), 'btn-outline-secondary', '<input type="hidden" name="to" value="archive">') ?><?php endif; ?>
        <?php if ($m['folder'] !== 'spam'): ?><?= $btn('inbox/' . $id . '/move', e(t('Spam')), 'btn-outline-secondary', '<input type="hidden" name="to" value="spam">') ?><?php endif; ?>
        <?php if ($m['folder'] !== 'inbox'): ?><?= $btn('inbox/' . $id . '/move', e(t('To inbox')), 'btn-outline-secondary', '<input type="hidden" name="to" value="inbox">') ?><?php endif; ?>
        <?php if ($m['folder'] !== 'trash'): ?><?= $btn('inbox/' . $id . '/move', e(t('Trash')), 'btn-outline-danger', '<input type="hidden" name="to" value="trash">') ?><?php endif; ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h1 class="h5 mb-1"><?= e($m['subject'] ?: t('(no subject)')) ?></h1>
        <div class="small">
            <strong><?= e($m['from_name'] ?: $m['from_email']) ?></strong>
            <span class="text-body-secondary">&lt;<?= e($m['from_email']) ?>&gt;</span>
            <span class="text-body-secondary float-md-end"><?= e(human_date($m['received_at'], $tz, 'D, d M Y H:i')) ?></span>
        </div>
        <div class="small text-body-secondary"><?= e(t('To:')) ?> <?= e($m['to_emails'] ?: '—') ?><?= $m['cc_emails'] ? ' · ' . e(t('Cc:')) . ' ' . e($m['cc_emails']) : '' ?></div>
        <?php if ($campaign): ?><div class="small mt-1"><span class="badge text-bg-info"><?= e(t('Reply to campaign')) ?></span> <a href="<?= e(url('campaigns/' . (int) $campaign['id'])) ?>"><?= e($campaign['name']) ?></a></div><?php endif; ?>
        <?php if ((int) $m['has_attachments']): ?>
            <div class="small mt-2">
                <?php if (!$attachments): ?>
                    <span class="text-body-secondary"><i class="bi bi-paperclip"></i> <?= e(t('This message has attachments that were not saved here (messages fetched before attachments were supported). Open it in your mail provider to get them.')) ?></span>
                <?php endif; ?>
                <?php foreach ($attachments as $a): $kept = (string) $a['stored_name'] !== ''; $risky = \App\Services\AttachmentRules::isRisky((string) $a['original_name']); ?>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <i class="bi bi-paperclip"></i>
                        <?php if ($kept): ?>
                            <a href="<?= e(url('inbox/attachment/' . (int) $a['id'])) ?>"><?= e($a['original_name']) ?></a>
                        <?php else: ?>
                            <span><?= e($a['original_name']) ?></span>
                        <?php endif; ?>
                        <span class="text-body-secondary">(<?= e(\App\Services\AttachmentRules::humanSize((int) $a['size_bytes'])) ?>)</span>
                        <?php if (!$kept): ?><span class="badge text-bg-secondary"><?= e(t('too large to keep; get it from your mail provider')) ?></span><?php endif; ?>
                        <?php if ($risky): ?><span class="badge text-bg-warning" title="<?= e(t('Programs, scripts and macro documents can carry viruses. Only open it if you were expecting it and trust the sender.')) ?>"><?= e(t('could be unsafe')) ?></span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if ($doc !== null): ?>
            <?php if ($doc['blocked'] > 0 && !$images): ?>
                <div class="alert alert-secondary py-2 small d-flex justify-content-between align-items-center">
                    <span><?= e(t('Remote images were blocked (:n). Loading them tells the sender you opened this email.', ['n' => (int) $doc['blocked']])) ?></span>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url($self . '?images=1')) ?>"><?= e(t('Show images')) ?></a>
                </div>
            <?php endif; ?>
            <iframe sandbox="allow-popups allow-popups-to-escape-sandbox" title="<?= e(t('Message')) ?>" class="w-100 border-0" style="min-height:420px;height:60vh" referrerpolicy="no-referrer"
                srcdoc="<?= e($doc['html']) ?>"></iframe>
        <?php else: ?>
            <div style="white-space:normal;word-wrap:break-word"><?= $textHtml ?: '<span class="text-body-secondary">' . e(t('(empty message)')) . '</span>' ?></div>
        <?php endif; ?>
    </div>
</div>

<?php if ($thread): ?>
<div class="card">
    <div class="card-header fw-semibold"><?= e(t('Rest of this conversation')) ?></div>
    <ul class="list-group list-group-flush">
        <?php foreach ($thread as $t): ?>
            <li class="list-group-item"><a class="text-decoration-none" href="<?= e(url('inbox/' . (int) $t['id'])) ?>">
                <div class="d-flex justify-content-between"><span class="fw-semibold text-body"><?= e($t['from_name'] ?: $t['from_email']) ?> <?= $t['folder'] === 'sent' ? '<span class="badge text-bg-light border">' . e(t('Sent')) . '</span>' : '' ?></span>
                    <span class="small text-body-secondary"><?= e(human_date($t['received_at'], $tz, 'd M Y, H:i')) ?></span></div>
                <div class="small text-body-secondary text-truncate"><?= e(preg_replace('/\s+/', ' ', (string) $t['snippet'])) ?></div></a></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>
