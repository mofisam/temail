<?php /** @var array $staff @var array $roles @var array $perms @var array $recent @var ?array $created @var array $me */
$permBoxes = static function (array $have, string $idp) use ($perms): void {
    foreach ($perms as $k => [$label, $help]): ?>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="perms[]" value="<?= e($k) ?>" id="<?= e($idp . $k) ?>" <?= in_array($k, $have, true) ? 'checked' : '' ?>>
            <label class="form-check-label" for="<?= e($idp . $k) ?>"><?= e(t($label)) ?> <span class="text-body-secondary small">— <?= e(t($help)) ?></span></label></div>
    <?php endforeach;
}; ?>
<h1 class="h4 mb-3"><?= e(t('Staff and roles')) ?></h1>
<?php if ($created): ?>
    <div class="alert alert-warning"><div class="fw-semibold"><?= e(t('One-time password for :email', ['email' => $created['email']])) ?></div>
        <input class="form-control font-monospace my-2" readonly onclick="this.select()" value="<?= e($created['password']) ?>" aria-label="<?= e(t('One-time password')) ?>">
        <div class="small"><?= e(t('Shown only now. Send it to them privately. They must choose their own password and set up two-step sign-in at first sign-in.')) ?></div></div>
<?php endif; ?>
<div class="card mb-4"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th><?= e(t('Person')) ?></th><th><?= e(t('Role')) ?></th><th><?= e(t('Two-step')) ?></th><th><?= e(t('Last sign-in')) ?></th><th></th></tr></thead><tbody>
    <?php foreach ($staff as $s): $self = (int) $s['id'] === (int) $me['id']; ?>
        <tr>
            <td><strong><?= e($s['name']) ?></strong><?= $self ? ' <span class="badge text-bg-secondary">' . e(t('You')) . '</span>' : '' ?><div class="small text-body-secondary"><?= e($s['email']) ?></div>
                <?= $s['status'] === 'suspended' ? '<span class="badge text-bg-danger">' . e(t('Suspended')) . '</span>' : '' ?>
                <?= (int) $s['must_change_password'] === 1 ? '<span class="badge text-bg-warning">' . e(t('Must change password')) . '</span>' : '' ?></td>
            <td>
                <?php if ($self): ?><?= e($s['role_name']) ?>
                <?php else: ?>
                <form class="d-flex gap-1" method="post" action="<?= e(url('admin/staff/' . (int) $s['id'])) ?>"><?= csrf_field() ?>
                    <select class="form-select form-select-sm" name="role_id" aria-label="<?= e(t('Role for :name', ['name' => $s['name']])) ?>"><?php foreach ($roles as $r): ?><option value="<?= (int) $r['id'] ?>" <?= (int) $r['id'] === (int) $s['role_id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select>
                    <select class="form-select form-select-sm" name="status" aria-label="<?= e(t('Status')) ?>"><option value="active" <?= $s['status'] === 'active' ? 'selected' : '' ?>><?= e(t('Active')) ?></option><option value="suspended" <?= $s['status'] === 'suspended' ? 'selected' : '' ?>><?= e(t('Suspended')) ?></option></select>
                    <button class="btn btn-sm btn-outline-primary"><?= e(t('Save')) ?></button></form>
                <?php endif; ?>
            </td>
            <td><?= (int) $s['has_2fa'] === 1 ? '<span class="badge text-bg-success">' . e(t('On')) . '</span>' : '<span class="badge text-bg-warning">' . e(t('Not yet')) . '</span>' ?></td>
            <td class="small"><?= $s['last_login_at'] ? e(human_date($s['last_login_at'], user_tz())) : e(t('Never')) ?></td>
            <td class="text-end text-nowrap">
                <?php if (!$self): ?>
                    <form class="d-inline" method="post" action="<?= e(url('admin/staff/' . (int) $s['id'] . '/reset-password')) ?>" data-confirm="<?= e(t('Make a new one-time password for :name?', ['name' => $s['name']])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><?= e(t('Reset password')) ?></button></form>
                    <form class="d-inline" method="post" action="<?= e(url('admin/staff/' . (int) $s['id'] . '/reset-2fa')) ?>" data-confirm="<?= e(t('Reset two-step sign-in for :name?', ['name' => $s['name']])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><?= e(t('Reset 2-step')) ?></button></form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
<div class="row g-4">
<div class="col-lg-5"><div class="card"><div class="card-header fw-semibold"><?= e(t('Add a staff member')) ?></div>
    <form class="card-body" method="post" action="<?= e(url('admin/staff')) ?>"><?= csrf_field() ?>
        <div class="mb-2"><label class="form-label" for="sn"><?= e(t('Name')) ?></label><input class="form-control" id="sn" name="name" value="<?= old('name') ?>" maxlength="120" required></div>
        <div class="mb-2"><label class="form-label" for="se"><?= e(t('Email')) ?></label><input class="form-control" id="se" type="email" name="email" value="<?= old('email') ?>" required></div>
        <div class="mb-3"><label class="form-label" for="sr"><?= e(t('Role')) ?></label><select class="form-select" id="sr" name="role_id"><?php foreach ($roles as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-primary"><?= e(t('Add and make a one-time password')) ?></button></form></div>
    <div class="card mt-4"><div class="card-header d-flex justify-content-between"><?= e(t('Recent activity')) ?> <a class="small" href="<?= e(url('admin/audit')) ?>"><?= e(t('All')) ?></a></div><ul class="list-group list-group-flush small">
        <?php foreach ($recent as $r): ?><li class="list-group-item"><strong><?= e($r['staff_name'] ?? '?') ?></strong> <code><?= e($r['action']) ?></code> <span class="text-body-secondary"><?= e($r['detail'] ?? '') ?></span></li><?php endforeach; ?>
        <?php if (!$recent): ?><li class="list-group-item text-body-secondary"><?= e(t('Nothing yet.')) ?></li><?php endif; ?></ul></div></div>
<div class="col-lg-7"><div class="card"><div class="card-header fw-semibold"><?= e(t('Roles')) ?></div><div class="card-body">
    <?php foreach ($roles as $r): $have = \App\Services\StaffRules::granted($r); ?>
        <form class="border rounded p-3 mb-3" method="post" action="<?= e(url('admin/roles/' . (int) $r['id'])) ?>"><?= csrf_field() ?>
            <?php if ((int) $r['is_founder'] === 1): ?>
                <div class="fw-semibold"><?= e($r['name']) ?> <span class="badge text-bg-dark"><?= e(t('Everything')) ?></span></div>
                <div class="small text-body-secondary"><?= e(t(':n member(s).', ['n' => (int) $r['members']])) ?> <?= e(t('Only Founders can manage staff and roles. This role is locked.')) ?></div>
            <?php else: ?>
                <div class="d-flex gap-2 mb-2"><input class="form-control form-control-sm" name="name" value="<?= e($r['name']) ?>" maxlength="60" aria-label="<?= e(t('Role name')) ?>"><span class="small text-body-secondary align-self-center text-nowrap"><?= e(t(':n member(s)', ['n' => (int) $r['members']])) ?></span></div>
                <?php $permBoxes($have, 'r' . (int) $r['id'] . '_'); ?>
                <div class="mt-2 d-flex gap-2"><button class="btn btn-sm btn-outline-primary"><?= e(t('Save role')) ?></button>
                    <?php if ((int) $r['members'] === 0): ?><button class="btn btn-sm btn-outline-danger" formaction="<?= e(url('admin/roles/' . (int) $r['id'] . '/delete')) ?>" data-confirm="<?= e(t('Delete this role?')) ?>"><?= e(t('Delete')) ?></button><?php endif; ?></div>
            <?php endif; ?>
        </form>
    <?php endforeach; ?>
    <form class="border rounded p-3 bg-body-tertiary" method="post" action="<?= e(url('admin/roles')) ?>"><?= csrf_field() ?>
        <div class="fw-semibold mb-2"><?= e(t('New role')) ?></div>
        <input class="form-control form-control-sm mb-2" name="name" value="<?= old('role_name') ?>" maxlength="60" placeholder="<?= e(t('Role name, for example Accountant')) ?>" aria-label="<?= e(t('New role name')) ?>" required>
        <?php $permBoxes([], 'new_'); ?>
        <button class="btn btn-sm btn-primary mt-2"><?= e(t('Create role')) ?></button></form>
</div></div></div>
</div>
