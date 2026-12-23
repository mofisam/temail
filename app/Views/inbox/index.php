<?php /** @var array $messages @var string $folder @var string $q @var bool $unreadOnly @var array $unread @var int $total @var int $page @var int $pages @var bool $hasMailbox @var ?string $syncedAt @var array $errors */
$tz = user_tz();
$back = 'inbox?' . http_build_query(array_filter(['f' => $folder, 'q' => $q, 'unread' => $unreadOnly ? '1' : '', 'page' => $page > 1 ? $page : '']));
$tabs = ['inbox' => t('Inbox'), 'starred' => t('Starred'), 'sent' => t('Sent'), 'archive' => t('Archive'), 'spam' => t('Spam'), 'trash' => t('Trash')];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('Inbox')) ?></h1>
    <div class="d-flex gap-2">
        <form method="post" action="<?= e(url('inbox/sync')) ?>"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
            <button class="btn btn-outline-secondary"><i class="bi bi-arrow-repeat"></i> <?= e(t('Check mail')) ?></button></form>
        <a class="btn btn-primary" href="<?= e(url('inbox/compose')) ?>"><i class="bi bi-pencil-square"></i> <?= e(t('Compose')) ?></a>
    </div>
</div>

<?php if (!$hasMailbox): ?>
    <div class="alert alert-info"><?= th('To receive mail, add a mailbox (IMAP) in :link. Use the same address you send from if you also want bounce reports.', ['link' => '<a class="alert-link" href="' . e(url('settings/mailboxes/create')) . '">' . e(t('Settings → Mailboxes')) . '</a>']) ?></div>
<?php endif; ?>
<?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle"></i> <?= e($err) ?></div><?php endforeach; ?>

<ul class="nav nav-pills mb-3 flex-wrap gap-1">
    <?php foreach ($tabs as $k => $label): ?>
        <li class="nav-item"><a class="nav-link py-1 <?= $folder === $k ? 'active' : '' ?>" href="<?= e(url('inbox?f=' . $k)) ?>">
            <?= e($label) ?><?php if (!empty($unread[$k]) && $k !== 'sent'): ?> <span class="badge text-bg-<?= $folder === $k ? 'light' : 'primary' ?>"><?= (int) $unread[$k] ?></span><?php endif; ?></a></li>
    <?php endforeach; ?>
</ul>

<form class="row g-2 mb-3" method="get" action="<?= e(url('inbox')) ?>">
    <input type="hidden" name="f" value="<?= e($folder) ?>">
    <div class="col-sm-6 col-lg-4"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search sender, subject or text')) ?>" maxlength="100"></div>
    <div class="col-auto d-flex align-items-center"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="unread" name="unread" value="1" <?= $unreadOnly ? 'checked' : '' ?>><label class="form-check-label" for="unread"><?= e(t('Unread only')) ?></label></div></div>
    <div class="col-auto"><button class="btn btn-outline-secondary"><?= e(t('Search')) ?></button></div>
</form>

<?php if (!$messages): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5"><i class="bi bi-inbox fs-1"></i><p class="mt-2 mb-0"><?= e(t('Nothing here.')) ?></p></div></div>
<?php else: ?>
<form method="post" action="<?= e(url('inbox/bulk')) ?>">
    <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="check-all"><label class="form-check-label small" for="check-all"><?= e(t('All')) ?></label></div>
            <span class="small text-body-secondary"><?= th(':n selected', ['n' => '<span id="sel-count">0</span>']) ?></span>
            <div class="btn-group btn-group-sm ms-auto flex-wrap">
                <button name="action" value="read" class="btn btn-outline-secondary" data-needs-selection><?= e(t('Mark read')) ?></button>
                <button name="action" value="unread" class="btn btn-outline-secondary" data-needs-selection><?= e(t('Mark unread')) ?></button>
                <button name="action" value="star" class="btn btn-outline-secondary" data-needs-selection><i class="bi bi-star"></i></button>
                <?php if ($folder !== 'archive'): ?><button name="action" value="archive" class="btn btn-outline-secondary" data-needs-selection><?= e(t('Archive')) ?></button><?php endif; ?>
                <?php if ($folder !== 'inbox'): ?><button name="action" value="inbox" class="btn btn-outline-secondary" data-needs-selection><?= e(t('To inbox')) ?></button><?php endif; ?>
                <?php if ($folder !== 'spam'): ?><button name="action" value="spam" class="btn btn-outline-secondary" data-needs-selection><?= e(t('Spam')) ?></button><?php endif; ?>
                <?php if ($folder !== 'trash'): ?><button name="action" value="trash" class="btn btn-outline-danger" data-needs-selection><?= e(t('Trash')) ?></button>
                <?php else: ?><button name="action" value="delete" class="btn btn-outline-danger" data-needs-selection data-confirm-click="<?= e(t('Delete the selected messages permanently?')) ?>"><?= e(t('Delete forever')) ?></button><?php endif; ?>
            </div>
        </div>
        <ul class="list-group list-group-flush">
        <?php foreach ($messages as $m):
            $unreadRow = (int) $m['is_read'] === 0;
            $who = $folder === 'sent' ? t('To:') . ' ' . ($m['to_emails'] ?: '—') : ($m['from_name'] ?: $m['from_email']); ?>
            <li class="list-group-item d-flex gap-2 align-items-start <?= $unreadRow ? 'bg-body-tertiary' : '' ?>">
                <input class="form-check-input row-check mt-2" type="checkbox" name="ids[]" value="<?= (int) $m['id'] ?>" aria-label="<?= e(t('Select')) ?>">
                <a class="text-decoration-none flex-grow-1 min-w-0" href="<?= e(url('inbox/' . (int) $m['id'])) ?>">
                    <div class="d-flex justify-content-between gap-2">
                        <span class="text-truncate <?= $unreadRow ? 'fw-bold' : '' ?> text-body"><?= (int) $m['is_starred'] ? '<i class="bi bi-star-fill text-warning"></i> ' : '' ?><?= e($who) ?></span>
                        <span class="small text-body-secondary text-nowrap"><?= e(human_date($m['received_at'], $tz, 'd M, H:i')) ?></span>
                    </div>
                    <div class="text-truncate <?= $unreadRow ? 'fw-semibold' : '' ?> text-body"><?= e($m['subject'] ?: t('(no subject)')) ?><?= (int) $m['has_attachments'] ? ' <i class="bi bi-paperclip"></i>' : '' ?></div>
                    <div class="small text-body-secondary text-truncate"><?= e(preg_replace('/\s+/', ' ', (string) $m['snippet'])) ?></div>
                </a>
            </li>
        <?php endforeach; ?>
        </ul>
        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="small text-body-secondary"><?= e(t(':n message(s)', ['n' => number_format($total)])) ?><?= $syncedAt ? ' · ' . e(t('last checked :date', ['date' => human_date($syncedAt, $tz, 'd M, H:i')])) : '' ?></span>
            <?php $path = 'inbox'; $query = array_filter(['f' => $folder, 'q' => $q, 'unread' => $unreadOnly ? '1' : '']); require __DIR__ . '/../partials/pagination.php'; ?>
        </div>
    </div>
</form>
<?php endif; ?>
