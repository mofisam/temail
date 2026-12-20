<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Database;
use App\Core\Request;
use App\Services\InstallationRules;

/** Admin → Installations: every self-hosted copy that has activated a token, and when it last checked in. */
final class InstallationController extends AdminController
{
    public function index(): void
    {
        $q = Request::str('q', 80);
        $state = Request::str('state', 10);
        $where = "t.edition = 'selfhosted'";
        $params = [];
        if ($q !== '') {
            $where .= ' AND (a.domain LIKE ? OR t.issued_to LIKE ? OR t.token_hint LIKE ? OR a.owner_name LIKE ? OR a.owner_email LIKE ? OR a.owner_company LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params = [$like, $like, $like, $like, $like, $like];
        }
        $rows = Database::conn()->all(
            "SELECT a.id, a.domain, a.app_version, a.integrity_status, a.integrity_detail, a.ip_address, a.last_check_at, a.created_at, a.is_active, a.owner_name, a.owner_email, a.owner_company,
                    t.id AS token_id, t.token_hint, t.status AS token_status, t.issued_to, t.expires_at, p.name AS plan_name
               FROM license_activations a
               JOIN license_tokens t ON t.id = a.token_id
               LEFT JOIN plans p ON p.id = t.plan_id
              WHERE {$where}
              ORDER BY a.is_active DESC, a.last_check_at DESC, a.id DESC LIMIT 500",
            $params
        );
        $now = time();
        foreach ($rows as &$r) {
            $r['health'] = InstallationRules::health($r['last_check_at'], (int) $r['is_active'], (string) $r['token_status'], $now);
        }
        unset($r);
        $counts = InstallationRules::counts(array_map(static fn($r) => $r['health'], $rows));
        if (isset($counts[$state])) {
            $rows = array_values(array_filter($rows, static fn($r) => $r['health']['state'] === $state));
        }
        $this->view('admin/installations/index', ['title' => 'Installations', 'rows' => $rows, 'counts' => $counts, 'q' => $q, 'state' => $state, 'strict' => \App\Models\Setting::get('integrity_enforce', '0') === '1']);
    }

    public function strict(): void
    {
        \App\Models\Setting::set('integrity_enforce', Request::post('on', '') === '1' ? '1' : '0');
        flash('success', Request::post('on', '') === '1' ? 'Strict mode is on: copies with modified program files lose their license at the next check.' : 'Strict mode is off: modified copies are only flagged.');
        redirect('admin/installations');
    }
}
