<?php /** @var array $forms @var string $base */ ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Sign-up forms</h1>
    <a class="btn btn-primary" href="<?= e(url('forms/create')) ?>"><i class="bi bi-plus-lg"></i> New form</a>
</div>
<p class="text-body-secondary">Let people subscribe themselves. Share the link, or paste the embed code on your website. New subscribers land in the group you choose.</p>

<?php if (!$forms): ?>
    <div class="card"><div class="card-body text-center text-body-secondary py-5"><i class="bi bi-ui-checks fs-1"></i>
        <p class="mt-2 mb-3">No forms yet.</p><a class="btn btn-primary" href="<?= e(url('forms/create')) ?>">Create your first form</a></div></div>
<?php else: ?>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Form</th><th>Group</th><th>Opt-in</th><th class="text-end">Joined</th><th class="text-end">Waiting to confirm</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($forms as $f): ?>
        <tr>
            <td><a class="fw-semibold text-decoration-none" href="<?= e(url('forms/' . (int) $f['id'] . '/edit')) ?>"><?= e($f['name']) ?></a>
                <?= (int) $f['is_active'] ? '' : '<span class="badge text-bg-secondary">off</span>' ?>
                <div class="small text-body-secondary text-truncate" style="max-width:24rem"><?= e($base . '/f/' . $f['public_key']) ?></div></td>
            <td><?= e($f['group_name']) ?></td>
            <td><?= (int) $f['double_opt_in'] ? 'Double (email confirm)' : 'Single' ?></td>
            <td class="text-end"><?= number_format((int) $f['joined']) ?></td>
            <td class="text-end"><?= number_format((int) $f['waiting']) ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('forms/' . (int) $f['id'] . '/edit')) ?>">Edit / embed</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
<?php endif; ?>
