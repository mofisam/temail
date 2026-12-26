<?php /** @var ?array $s @var array $groups @var array $old */
use App\Services\SegmentRules as R;
$editing = $s !== null;
$name = (string) ($old['name'] ?? ($s['name'] ?? ''));
$match = (string) ($old['match_type'] ?? ($s['match_type'] ?? 'all'));
$rows = isset($old['cond']) && is_array($old['cond']) ? array_values($old['cond']) : ($s['conditions'] ?? []);
while (count($rows) < 3) { $rows[] = ['type' => '', 'value' => '']; }
$rows = array_slice($rows, 0, R::MAX_CONDITIONS);
?>
<h1 class="h4 mb-3"><?= e($editing ? t('Edit segment') : t('New segment')) ?></h1>
<form method="post" action="<?= e(url($editing ? 'segments/' . (int) $s['id'] : 'segments')) ?>" id="segform" class="card mb-3">
    <?= csrf_field() ?>
    <div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label" for="name"><?= e(t('Name')) ?></label><input class="form-control" id="name" name="name" maxlength="100" required value="<?= e($name) ?>"></div>
            <div class="col-md-6"><label class="form-label" for="match_type"><?= e(t('A contact matches when')) ?></label>
                <select class="form-select" id="match_type" name="match_type">
                    <option value="all" <?= $match === 'all' ? 'selected' : '' ?>><?= e(t('all conditions are true')) ?></option>
                    <option value="any" <?= $match === 'any' ? 'selected' : '' ?>><?= e(t('any condition is true')) ?></option>
                </select></div>
        </div>
        <?php foreach ($rows as $i => $row): $type = (string) ($row['type'] ?? ''); $kind = R::TYPES[$type][1] ?? ''; ?>
            <div class="row g-2 mb-2 align-items-center">
                <div class="col-md-6"><select class="form-select" name="cond[<?= $i ?>][type]" aria-label="<?= e(t('Condition')) ?>">
                    <option value=""><?= e(t('Choose a condition')) ?></option>
                    <?php foreach (R::TYPES as $k => [$label]): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e(t($label, ['n' => 'N'])) ?></option><?php endforeach; ?>
                </select></div>
                <div class="col-md-6 d-flex gap-2">
                    <input class="form-control" name="cond[<?= $i ?>][key]" maxlength="40" placeholder="<?= e(t('Field name (custom field only)')) ?>" value="<?= e((string) ($row['key'] ?? '')) ?>" aria-label="<?= e(t('Field name (custom field only)')) ?>">
                    <select class="form-select seg-group" name="cond[<?= $i ?>][value]" aria-label="<?= e(t('Group')) ?>" <?= $kind === 'group' ? '' : 'hidden disabled' ?>>
                        <?php foreach ($groups as $g): ?><option value="<?= (int) $g['id'] ?>" <?= (string) ($row['value'] ?? '') === (string) $g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?>
                    </select>
                    <input class="form-control seg-text" name="cond[<?= $i ?>][value]" maxlength="190" placeholder="<?= e(t('Value: days, source, domain or text')) ?>" value="<?= $kind === 'group' ? '' : e((string) ($row['value'] ?? '')) ?>" aria-label="<?= e(t('Value')) ?>" <?= $kind === 'group' ? 'hidden disabled' : '' ?>>
                </div>
            </div>
        <?php endforeach; ?>
        <div class="form-text"><?= e(t('Leave unused rows empty. Use the field name only for "Custom field equals".')) ?></div>
    </div>
    <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
        <button class="btn btn-primary"><?= e(t('Save segment')) ?></button>
        <button class="btn btn-outline-secondary" type="button" id="seg-preview"><?= e(t('Count matching contacts')) ?></button>
        <span class="small text-body-secondary" id="seg-result" role="status"></span>
        <a class="btn btn-link ms-auto" href="<?= e(url('segments')) ?>"><?= e(t('Cancel')) ?></a>
    </div>
</form>
<script>
document.querySelectorAll('#segform select[name$="[type]"]').forEach(function (sel) {
    function sync() {
        var row = sel.closest('.row'), g = row.querySelector('.seg-group'), t = row.querySelector('.seg-text');
        var isGroup = sel.value === 'in_group' || sel.value === 'not_in_group';
        g.hidden = !isGroup; g.disabled = !isGroup; t.hidden = isGroup; t.disabled = isGroup;
    }
    sel.addEventListener('change', sync); sync();
});
document.getElementById('seg-preview').addEventListener('click', function () {
    var f = document.getElementById('segform'), out = document.getElementById('seg-result');
    out.textContent = '…';
    fetch(<?= json_encode(url('segments/preview')) ?>, {method: 'POST', body: new FormData(f), credentials: 'same-origin'})
        .then(function (r) { return r.json(); })
        .then(function (j) { out.textContent = j.message; })
        .catch(function () { out.textContent = <?= json_encode(t('Could not count right now.')) ?>; });
});
</script>
