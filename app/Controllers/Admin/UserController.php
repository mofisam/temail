<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Models\StaffLog;
use App\Models\User;
use App\Services\Auth;

final class UserController extends AdminController
{
    public function index(): void
    {
        $this->view('admin/users/index', [
            'title' => 'Users',
            'users' => User::listWithLicense(),
        ]);
    }

    public function suspend(int $id): void
    {
        $u = $this->target($id);
        User::update($id, ['status' => 'suspended']);
        StaffLog::log($this->staff(), 'user.suspend', 'user', $id, $u['email']);
        flash('success', t(':email has been suspended.', ['email' => $u['email']]));
        redirect('admin/users');
    }

    /** Also clears any login lockout. */
    public function activate(int $id): void
    {
        $u = $this->target($id);
        User::update($id, ['status' => 'active', 'failed_logins' => 0, 'locked_until' => null]);
        StaffLog::log($this->staff(), 'user.activate', 'user', $id, $u['email']);
        flash('success', t(':email is active.', ['email' => $u['email']]));
        redirect('admin/users');
    }

    private function target(int $id): array
    {
        $u = User::find($id);
        if (!$u) {
            $this->abort(404, 'User not found.');
        }
        return $u;
    }
}
