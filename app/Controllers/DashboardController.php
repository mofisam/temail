<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\LicenseToken;
use App\Models\User;
use App\Models\UsageCounter;
use App\Services\Account;
use App\Services\Auth;
use App\Services\LicenseService;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $user = Auth::user();
        $data = [
            'title' => 'Dashboard',
            'user'  => $user,
            'lic'   => LicenseService::current($user),
            'upgradeUrl' => \App\Core\Edition::selfHosted() ? url('license') : url('license/upgrade'),
        ];
        if ($user['role'] !== 'super_admin') {
            $aid = Account::id();
            $db = \App\Core\Database::conn();
            $data['counts'] = [
                'contacts'  => (int) $db->value("SELECT COUNT(*) FROM contacts WHERE user_id = ? AND status = 'subscribed'", [$aid]),
                'campaigns' => (int) $db->value('SELECT COUNT(*) FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND kind = \'bulk\'', [$aid]),
                'sent'      => UsageCounter::used($aid),
                'queued'    => (int) $db->value("SELECT COUNT(*) FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND status IN ('scheduled','sending')", [$aid]),
            ];

            if (($user['owner_id'] ?? null) === null) {
                $steps = \App\Services\Onboarding::steps([
                    'smtp_verified' => (int) $db->value('SELECT COUNT(*) FROM smtp_accounts WHERE user_id = ? AND is_verified = 1', [$aid]),
                    'contacts' => (int) $db->value('SELECT COUNT(*) FROM contacts WHERE user_id = ?', [$aid]),
                    'campaigns' => $data['counts']['campaigns'],
                    'cron_seen' => (bool) $db->value("SELECT 1 FROM cron_runs WHERE job = 'send_queue' AND finished_at IS NOT NULL LIMIT 1"),
                    'sent' => $data['counts']['sent'],
                ]);
                $data['onboarding'] = ['steps' => $steps] + \App\Services\Onboarding::progress($steps);
            }

            // Last 30 days of delivery, for the flow bar.
            $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
            $f = $db->one(
                "SELECT COUNT(*) AS attempted,
                        SUM(r.status IN ('sent','delivered','complained')) AS delivered,
                        SUM(r.open_count > 0) AS opened,
                        SUM(r.click_count > 0) AS clicked,
                        SUM(r.status IN ('bounced_hard','bounced_soft')) AS bounced,
                        SUM(r.unsubscribed_at IS NOT NULL) AS unsubscribed
                   FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id
                  WHERE c.user_id = ? AND r.sent_at >= ?",
                [$aid, $since]
            ) ?: [];
            $data['flow'] = [
                'attempted' => (int) ($f['attempted'] ?? 0), 'delivered' => (int) ($f['delivered'] ?? 0),
                'opened' => (int) ($f['opened'] ?? 0), 'clicked' => (int) ($f['clicked'] ?? 0),
                'bounced' => (int) ($f['bounced'] ?? 0), 'unsubscribed' => (int) ($f['unsubscribed'] ?? 0),
            ];

            // Emails sent per day, last 14 days (UTC), zero-filled.
            $days = [];
            for ($i = 13; $i >= 0; $i--) {
                $days[gmdate('Y-m-d', time() - $i * 86400)] = 0;
            }
            $rows = $db->all(
                'SELECT DATE(r.sent_at) AS d, COUNT(*) AS n FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id
                  WHERE c.user_id = ? AND r.sent_at >= ? GROUP BY DATE(r.sent_at)',
                [$aid, gmdate('Y-m-d 00:00:00', time() - 13 * 86400)]
            );
            foreach ($rows as $r) {
                if (isset($days[$r['d']])) {
                    $days[$r['d']] = (int) $r['n'];
                }
            }
            $data['daily'] = $days;

            $data['recent'] = \App\Models\Campaign::listFor($aid, '', 1, 5);
            $data['upcoming'] = $db->all(
                "SELECT id, name, scheduled_at, timezone FROM campaigns
                  WHERE user_id = ? AND automation_step_id IS NULL AND status = 'scheduled' AND scheduled_at IS NOT NULL
                  ORDER BY scheduled_at ASC LIMIT 4",
                [$aid]
            );
            $data['inboxUnread'] = inbox_unread();
            $data['contactsTotal'] = (int) $db->value('SELECT COUNT(*) FROM contacts WHERE user_id = ?', [$aid]);
            $data['setup'] = [
                'smtp'      => (int) $db->value('SELECT COUNT(*) FROM smtp_accounts WHERE user_id = ?', [$aid]) > 0,
                'contacts'  => $data['contactsTotal'] > 0,
                'templates' => (int) $db->value('SELECT COUNT(*) FROM templates WHERE user_id = ?', [$aid]) > 0,
                'campaign'  => $data['counts']['campaigns'] > 0,
            ];
        }
        if ($user['role'] === 'super_admin') {
            $data['tokenCounts'] = LicenseToken::statusCounts();
            $data['userCount'] = User::count();
        }
        $this->view('dashboard/index', $data);
    }
}
