<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Database;
use App\Services\StaffAuth;

/** HOSTED EDITION ONLY. The staff landing page: only the numbers the signed-in role may see. */
final class HomeController extends AdminController
{
    public function index(): void
    {
        $db = Database::conn();
        $cards = [];
        if (StaffAuth::can('tokens')) {
            $cards[] = ['License tokens in use', (int) $db->value("SELECT COUNT(*) FROM license_tokens WHERE status = 'active'"), 'admin/tokens'];
        }
        if (StaffAuth::can('users')) {
            $cards[] = ['Customer accounts', (int) $db->value("SELECT COUNT(*) FROM users WHERE role = 'owner'"), 'admin/users'];
        }
        if (StaffAuth::can('payments')) {
            $cards[] = ['Paid in the last 30 days', (int) $db->value("SELECT COUNT(*) FROM payments WHERE status = 'paid' AND paid_at > ?", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]), 'admin/payments'];
        }
        if (StaffAuth::can('installations')) {
            $cards[] = ['Self-hosted installations', (int) $db->value('SELECT COUNT(*) FROM license_activations WHERE is_active = 1 AND instance_id IS NOT NULL'), 'admin/installations'];
        }
        $this->view('admin/home', ['title' => 'Overview', 'cards' => $cards]);
    }
}
