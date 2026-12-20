<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Request;
use App\Models\Staff;
use App\Models\StaffLog;

/** HOSTED EDITION ONLY. What staff did. */
final class AuditController extends AdminController
{
    public function index(): void
    {
        $who = (int) Request::query('staff', 0);
        $this->view('admin/audit/index', [
            'title' => 'Activity log', 'rows' => StaffLog::recent(300, $who > 0 ? $who : null), 'staff' => Staff::withRoles(), 'who' => $who,
        ]);
    }
}
