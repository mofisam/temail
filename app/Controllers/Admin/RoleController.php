<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Request;
use App\Models\Staff;
use App\Models\StaffLog;
use App\Models\StaffRole;
use App\Services\StaffAuth;
use App\Services\StaffRules;

/** HOSTED EDITION ONLY. Roles are lists of permissions. Founders only. The Founder role itself is locked. */
final class RoleController extends AdminController
{
    public function store(): void
    {
        $me = $this->staff();
        $name = Request::str('name', 60);
        $err = StaffRules::roleNameError($name);
        if ($err === null && \App\Core\Database::conn()->one('SELECT id FROM staff_roles WHERE name = ?', [$name])) {
            $err = 'A role with that name already exists.';
        }
        if ($err !== null) {
            flash('danger', $err);
            $this->back('admin/staff', ['role_name' => $name]);
        }
        $perms = StaffRules::cleanPermissions((array) ($_POST['perms'] ?? []));
        $id = StaffRole::insert(['name' => $name, 'permissions' => json_encode($perms), 'is_founder' => 0]);
        StaffLog::log($me, 'role.create', 'role', $id, $name . ': ' . implode(',', $perms));
        flash('success', t('Role ":name" created.', ['name' => $name]));
        redirect('admin/staff');
    }

    public function update(int $id): void
    {
        $me = $this->staff();
        $r = StaffRole::find($id) ?? $this->abort(404, 'Role not found.');
        if ((int) $r['is_founder'] === 1) {
            flash('warning', 'The Founder role cannot be changed.');
            redirect('admin/staff');
        }
        $name = Request::str('name', 60);
        $err = StaffRules::roleNameError($name);
        if ($err === null && \App\Core\Database::conn()->one('SELECT id FROM staff_roles WHERE name = ? AND id <> ?', [$name, $id])) {
            $err = 'A role with that name already exists.';
        }
        if ($err !== null) {
            flash('danger', $err);
            redirect('admin/staff');
        }
        $perms = StaffRules::cleanPermissions((array) ($_POST['perms'] ?? []));
        StaffRole::update($id, ['name' => $name, 'permissions' => json_encode($perms)]);
        foreach (Staff::where(['role_id' => $id]) as $s) {
            StaffAuth::revokeAll((int) $s['id']); // everyone in the role signs in again with the new powers
        }
        StaffLog::log($me, 'role.update', 'role', $id, $name . ': ' . implode(',', $perms));
        flash('success', t('Role ":name" saved. People in it must sign in again.', ['name' => $name]));
        redirect('admin/staff');
    }

    public function destroy(int $id): void
    {
        $me = $this->staff();
        $r = StaffRole::find($id) ?? $this->abort(404, 'Role not found.');
        if ((int) $r['is_founder'] === 1) {
            flash('warning', 'The Founder role cannot be deleted.');
            redirect('admin/staff');
        }
        if (Staff::where(['role_id' => $id])) {
            flash('danger', 'Move the people in this role to another role first.');
            redirect('admin/staff');
        }
        StaffRole::delete($id);
        StaffLog::log($me, 'role.delete', 'role', $id, $r['name']);
        flash('success', 'Role deleted.');
        redirect('admin/staff');
    }
}
