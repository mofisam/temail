<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Config;
use App\Core\AdminController;
use App\Core\Database;
use App\Services\Health;
use App\Services\IntegrityService;
use App\Services\PaystackClient;
use App\Services\PlatformStatus;
use App\Services\VendorMail;

/** HOSTED EDITION ONLY. Admin → Status: is the platform itself healthy? */
final class StatusController extends AdminController
{
    public function index(): void
    {
        $db = Database::conn();
        $now = time();
        $cron = [];
        foreach (['send_queue' => 5, 'fetch_mail' => 15, 'autoresponders' => 15, 'renewal_reminders' => 25 * 60] as $job => $maxMin) {
            $last = $db->value('SELECT MAX(finished_at) FROM cron_runs WHERE job = ? AND finished_at IS NOT NULL', [$job]);
            $cron[$job] = Health::cron($last ? (string) $last : null, $maxMin, $now);
        }
        $integrity = IntegrityService::scan()['status'] ?? null;
        $rows = PlatformStatus::evaluate([
            'cron' => $cron,
            'overdue_scheduled' => (int) $db->value("SELECT COUNT(*) FROM campaigns WHERE status = 'scheduled' AND automation_step_id IS NULL AND scheduled_at < ?", [gmdate('Y-m-d H:i:s', $now - 900)]),
            'paused_with_error' => (int) $db->value("SELECT COUNT(*) FROM campaigns WHERE status = 'paused' AND last_error IS NOT NULL AND automation_step_id IS NULL"),
            'unfulfilled_paid' => (int) $db->value("SELECT COUNT(*) FROM payments WHERE status = 'paid' AND token_id IS NULL AND token_enc IS NULL"),
            'paystack_ready' => PaystackClient::configured(),
            'paystack_test' => PaystackClient::configured() && PaystackClient::testMode(),
            'mail_ready' => VendorMail::configured(),
            'app_url' => VendorMail::appUrl(),
            'integrity_ok' => $integrity === 'ok' ? true : ($integrity === 'modified' ? false : null),
        ]);
        $this->view('admin/status/index', [
            'title' => 'Platform status', 'rows' => $rows, 'summary' => Health::summary($rows),
            'errors' => $db->all("SELECT job, started_at, errors, note FROM cron_runs WHERE errors > 0 ORDER BY id DESC LIMIT 8"),
        ]);
    }
}
