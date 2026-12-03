<?php /** @var array $f @var ?int $id @var ?string $key @var array $groups @var string $base */
$v = fn(string $k, string $d = '') => e((string) ($f[$k] ?? $d));
$double = array_key_exists('double_opt_in', $f) ? (int) $f['double_opt_in'] === 1 : true;
$active = array_key_exists('is_active', $f) ? (int) $f['is_active'] === 1 : true;
$link = $key ? $base . '/f/' . $key : '';
$iframe = $key ? '<iframe src="' . $link . '" width="100%" height="320" style="border:0" title="Subscribe"></iframe>' : '';
$html = $key ? "<form action=\"{$link}\" method=\"post\">\n  <input type=\"email\" name=\"email\" placeholder=\"Your email\" required>\n  <input type=\"text\" name=\"first_name\" placeholder=\"First name\">\n"
    . "  <input type=\"text\" name=\"website\" style=\"display:none\" tabindex=\"-1\" autocomplete=\"off\">\n  <button type=\"submit\">Subscribe</button>\n</form>" : '';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= $id ? 'Edit form' : 'New sign-up form' ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('forms')) ?>"><i class="bi bi-arrow-left"></i> All forms</a>
</div>
<div class="row g-3">
<div class="col-lg-6">
<form method="post" action="<?= e(url($id ? 'forms/' . (int) $id : 'forms')) ?>" class="card">
    <?= csrf_field() ?>
    <div class="card-body row g-3">
        <div class="col-12"><label class="form-label" for="name">Form name <span class="text-body-secondary small">(only you see this)</span></label>
            <input class="form-control" id="name" name="name" value="<?= $v('name') ?>" required maxlength="120"></div>
        <div class="col-12"><label class="form-label" for="group_id">New subscribers join</label>
            <select class="form-select" id="group_id" name="group_id" required>
                <option value="">— choose a group —</option>
                <?php foreach ($groups as $g): ?><option value="<?= (int) $g['id'] ?>" <?= (int) ($f['group_id'] ?? 0) === (int) $g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?>
            </select>
            <?php if (!$groups): ?><div class="form-text text-danger">Create a group first.</div><?php endif; ?></div>
        <div class="col-12"><div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="double_opt_in" name="double_opt_in" value="1" <?= $double ? 'checked' : '' ?>>
            <label class="form-check-label" for="double_opt_in">Ask people to confirm by email (recommended)</label></div>
            <div class="form-text">Stops people from being signed up by someone else, protects your sender reputation, and is required by law in many countries. Confirmation emails go out through your default sending account.</div></div>
        <div class="col-12"><label class="form-label" for="success_message">Thank-you message <span class="text-body-secondary small">(single opt-in only)</span></label>
            <input class="form-control" id="success_message" name="success_message" value="<?= $v('success_message') ?>" maxlength="255" placeholder="Thank you for subscribing!"></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= $active ? 'checked' : '' ?>><label class="form-check-label" for="is_active">Form is active</label></div></div>
    </div>
    <div class="card-footer d-flex gap-2">
        <button class="btn btn-primary">Save</button>
        <?php if ($id): ?>
            <button class="btn btn-outline-danger ms-auto" formaction="<?= e(url('forms/' . (int) $id . '/delete')) ?>" formnovalidate data-confirm-click="Delete this form? Its link and embed code will stop working.">Delete</button>
        <?php endif; ?>
    </div>
</form>
</div>
<div class="col-lg-6">
<?php if ($key): ?>
    <div class="card mb-3"><div class="card-header fw-semibold">Share</div><div class="card-body">
        <label class="form-label small" for="link">Link to the hosted page</label>
        <input class="form-control mb-3" id="link" readonly value="<?= e($link) ?>" onclick="this.select()">
        <label class="form-label small" for="iframe">Embed as a frame</label>
        <textarea class="form-control mb-3 font-monospace small" id="iframe" rows="2" readonly onclick="this.select()"><?= e($iframe) ?></textarea>
        <label class="form-label small" for="html">Or paste a plain form and style it yourself</label>
        <textarea class="form-control font-monospace small" id="html" rows="8" readonly onclick="this.select()"><?= e($html) ?></textarea>
        <div class="form-text">Keep the hidden <code>website</code> field: it catches spam bots.</div>
    </div></div>
<?php else: ?>
    <div class="alert alert-info">After you save, you get a link and embed code to put on your website.</div>
<?php endif; ?>
</div>
</div>
