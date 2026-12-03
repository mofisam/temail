<?php /** @var ?array $t @var array $starters @var string $chosen */
$editing = $t !== null && isset($t['id']);
$v = fn(string $k) => old($k, (string) ($t[$k] ?? ''));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= $editing ? 'Edit template' : 'New template' ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('templates')) ?>"><i class="bi bi-arrow-left"></i> All templates</a>
</div>

<?php if ($starters): ?>
    <div class="card mb-3">
        <div class="card-body">
            <div class="small text-body-secondary mb-2">Start from a layout (replaces what is in the editor):</div>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($starters as $key => $s): ?>
                    <a class="btn btn-sm <?= $chosen === $key ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e(url('templates/create?starter=' . $key)) ?>"><?= e($s['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url($editing ? 'templates/' . (int) $t['id'] : 'templates')) ?>">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-body row g-3">
            <div class="col-md-5"><label class="form-label" for="name">Template name</label>
                <input class="form-control" id="name" name="name" value="<?= $v('name') ?>" required maxlength="150"></div>
            <div class="col-md-3"><label class="form-label" for="category">Category (optional)</label>
                <input class="form-control" id="category" name="category" value="<?= $v('category') ?>" maxlength="60" placeholder="Newsletter"></div>
            <div class="col-md-12"><label class="form-label" for="subject">Subject line</label>
                <input class="form-control" id="subject" name="subject" value="<?= $v('subject') ?>" required maxlength="255">
                <div class="form-text">Merge tags work here too, for example <code>{{first_name|friend}}</code>.</div></div>
        </div>
    </div>
    <div class="card mb-3"><div class="card-body">
        <?php $htmlValue = $v('html_body'); $textValue = $v('text_body'); require __DIR__ . '/../partials/editor.php'; ?>
    </div></div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit">Save template</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('templates')) ?>">Cancel</a>
    </div>
</form>
