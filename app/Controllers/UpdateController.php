<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\ActivityLog;
use App\Services\Auth;
use App\Services\Migrator;

/** Settings → Updates: after uploading a new version of the files, bring the database up to date. Owner only. */
final class UpdateController extends Controller
{
    public function index(): void
    {
        $this->requireManager();
        $pending = Migrator::pendingNow();
        $history = Database::conn()->all('SELECT filename, applied_at FROM schema_migrations ORDER BY applied_at DESC, filename DESC LIMIT 10');
        $this->view('settings/updates', [
            'title' => 'Settings', 'tab' => 'updates', 'version' => Migrator::appVersion(), 'pending' => $pending, 'history' => $history,
        ]);
    }

    public function run(): void
    {
        $this->requireManager();
        @set_time_limit(300);
        $res = Migrator::run();
        if ($res['error'] !== null) {
            flash('danger', 'The update stopped: ' . $res['error'] . ' Nothing else was changed. Send this message to support.');
        } elseif ($res['done']) {
            ActivityLog::log((int) Auth::user()['id'], 'system.update', 'system', 0, implode(', ', $res['done']));
            flash('success', 'Database updated (' . count($res['done']) . ' change' . (count($res['done']) === 1 ? '' : 's') . ' applied).');
        } else {
            flash('success', 'Already up to date.');
        }
        redirect('settings/updates');
    }
}
