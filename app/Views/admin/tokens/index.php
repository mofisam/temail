<?php
/** @var array $tokens @var array $newTokens @var string $status @var string $search @var array $counts */
$tz = user_tz();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><?= e(t('License tokens')) ?></h1>
    <a class="btn btn-primary" href="<?= e(url('admin/tokens/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('Generate tokens')) ?></a>
</div>

<?php if (!empty($newTokens)): ?>
    <div class="alert alert-success">
        <div class="d-flex justify-content-between align-items-start">
            <strong><?= e(t('New tokens (shown only once)')) ?></strong>
            <button type="button" class="btn btn-sm btn-outline-success" data-copy-target="#new-tokens"><i class="bi bi-clipboard"></i> <?= e(t('Copy all')) ?></button>
        </div>
        <pre id="new-tokens" class="mb-0 mt-2 font-monospace"><?= e(implode("\n", $newTokens)) ?></pre>
    </div>
<?php endif; ?>

<form class="row g-2 mb-3" method="get" action="<?= e(url('admin/tokens')) ?>">
    <div class="col-sm-4 col-md-3">
        <select name="status" class="form-select" onchange="this.form.submit()">
            <option value=""><?= e(t('All statuses')) ?></option>
            <?php foreach ($counts as $s => $n): ?>
                <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(t(ucfirst($s))) ?> (<?= (int) $n ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-sm-8 col-md-5">
        <div class="input-group">
            <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="<?= e(t('Search buyer, email, payment ref or last 5 chars')) ?>">
            <button class="btn btn-outline-secondary"><i class="bi bi-search"></i></button>
        </div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= e(t('Token')) ?></th><th><?= e(t('Plan')) ?></th><th><?= e(t('Issued to')) ?></th><th><?= e(t('Type')) ?></th><th><?= e(t('Status')) ?></th>
                    <th><?= e(t('Domain(s)')) ?></th><th><?= e(t('Expires')) ?></th><th class="text-end"><?= e(t('Actions')) ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$tokens): ?>
                <tr><td colspan="8" class="text-center text-body-secondary py-4"><?= e(t('No tokens found.')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($tokens as $t): ?>
                <tr>
                    <td class="font-monospace">••••<?= e($t['token_hint']) ?><div class="small text-body-secondary">#<?= (int) $t['id'] ?><?= ($t['edition'] ?? 'hosted') === 'selfhosted' ? ' · ' . t('self-hosted') : '' ?></div></td>
                    <td><?= e($t['plan_name']) ?></td>
                    <td>
                        <?= e($t['issued_to'] ?: '—') ?>
                        <?php if ($t['holder_email']): ?><div class="small text-body-secondary"><?= e($t['holder_email']) ?></div><?php endif; ?>
                    </td>
                    <td><?= status_badge($t['grant_type']) ?></td>
                    <td><?= status_badge($t['status']) ?></td>
                    <td class="small">
                        <?= e($t['domains'] ?: '—') ?>
                        <div class="text-body-secondary"><?= e(t(':used/:max used', ['used' => (int) $t['active_domains'], 'max' => (int) $t['max_activations']])) ?></div>
                    </td>
                    <td class="small">
                        <?php if ($t['status'] === 'unused'): ?>
                            <span class="text-body-secondary"><?= e(t('on activation')) ?></span>
                        <?php else: ?>
                            <?= $t['expires_at'] ? e(human_date($t['expires_at'], $tz, 'd M Y')) : e(t('Never')) ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"><?= e(t('Manage')) ?></button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <?php
                                $action = function (string $path, string $label, string $icon, string $confirm = '', bool $danger = false) use ($t): void { ?>
                                    <li>
                                        <form method="post" action="<?= e(url('admin/tokens/' . (int) $t['id'] . '/' . $path)) ?>"
                                              <?= $confirm !== '' ? 'data-confirm="' . e(t($confirm)) . '"' : '' ?>>
                                            <?= csrf_field() ?>
                                            <button class="dropdown-item <?= $danger ? 'text-danger' : '' ?>"><i class="bi <?= e($icon) ?>"></i> <?= e(t($label)) ?></button>
                                        </form>
                                    </li>
                                <?php };
                                if ($t['status'] === 'active') { $action('suspend', 'Suspend', 'bi-pause-circle', 'Suspend this token? The holder is blocked immediately.'); }
                                if ($t['status'] === 'suspended') { $action('reactivate', 'Reactivate', 'bi-play-circle'); }
                                if ($t['status'] !== 'unused' && $t['status'] !== 'revoked') {
                                    $action('reset-domain', 'Reset domain binding', 'bi-arrow-repeat', 'Clear the domain binding so the holder can activate on a new domain?');
                                }
                                if ($t['status'] !== 'revoked') { $action('revoke', 'Revoke permanently', 'bi-slash-circle', 'Revoke this token permanently? This cannot be undone.', true); }
                                if ($t['status'] === 'unused') { $action('delete', 'Delete', 'bi-trash', 'Delete this unused token?', true); }
                                ?>
                                <?php if (in_array($t['status'], ['active', 'suspended', 'expired'], true) && $t['expires_at'] !== null): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li class="px-3 py-1">
                                        <form method="post" action="<?= e(url('admin/tokens/' . (int) $t['id'] . '/extend')) ?>" class="input-group input-group-sm">
                                            <?= csrf_field() ?>
                                            <input type="number" name="days" min="1" max="3650" value="30" class="form-control" style="width:5rem" aria-label="<?= e(t('Days')) ?>">
                                            <button class="btn btn-outline-primary"><?= e(t('+ days')) ?></button>
                                        </form>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
