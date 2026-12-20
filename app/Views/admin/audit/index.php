<?php /** @var array $rows @var array $staff @var int $who */ ?>
<h1 class="h4 mb-3">Activity log</h1>
<form class="mb-3 d-flex gap-2" method="get" action="<?= e(url('admin/audit')) ?>">
    <select class="form-select form-select-sm" style="max-width:16rem" name="staff" aria-label="Filter by person" onchange="this.form.submit()">
        <option value="0">Everyone</option>
        <?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $who === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
    </select>
</form>
<div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>When</th><th>Who</th><th>Did</th><th>Detail</th><th>From</th></tr></thead><tbody>
    <?php if (!$rows): ?><tr><td colspan="5" class="text-body-secondary p-3">Nothing logged yet.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
        <tr><td class="small text-nowrap"><?= e(human_date($r['created_at'], user_tz())) ?></td><td><?= e($r['staff_name'] ?? 'Unknown') ?></td><td><code><?= e($r['action']) ?></code></td><td class="small"><?= e($r['detail'] ?? '') ?></td><td class="small text-body-secondary"><?= e($r['ip_address'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
