<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Auth;

final class UserController extends Controller
{
    public function index(): void
    {
        $this->view('admin/users/index', [
            'title' => 'Users',
            'users' => User::listWithLicense(),
            'me'    => Auth::user(),
        ]);
    }

    public function suspend(int $id): void
    {
        $u = $this->target($id);
        User::update($id, ['status' => 'suspended']);
        ActivityLog::log((int) Auth::user()['id'], 'user.suspend', 'user', $id, $u['email']);
        flash('success', $u['email'] . ' has been suspended.');
        redirect('admin/users');
    }

    /** Also clears any login lockout. */
    public function activate(int $id): void
    {
        $u = $this->target($id);
        User::update($id, ['status' => 'active', 'failed_logins' => 0, 'locked_until' => null]);
        ActivityLog::log((int) Auth::user()['id'], 'user.activate', 'user', $id, $u['email']);
        flash('success', $u['email'] . ' is active.');
        redirect('admin/users');
    }

    private function target(int $id): array
    {
        $u = User::find($id);
        if (!$u) {
            $this->abort(404, 'User not found.');
        }
        if ($u['role'] === 'super_admin') {
            flash('warning', 'Super admin accounts cannot be changed here.');
            redirect('admin/users');
        }
        return $u;
    }
}
