<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Database;
use App\Models\User;

/**
 * Autoresponders ("welcome series"): when a contact joins a group they receive email 1, then email 2 after N hours, and so on.
 *
 * Sending reuses the campaign pipeline: every step owns one hidden campaign (campaigns.automation_step_id) that never
 * completes. Cron enrols people and, when a step is due, adds ONE pending recipient to that step's campaign; the normal
 * sender then delivers it with the same tracking, unsubscribe, throttling, limits, retries and bounce handling.
 */
final class AutoresponderService
{
    private const ENROL_LIMIT = 500;
    private const DUE_LIMIT = 500;
    private const RETRY_PAUSED_AFTER = 1800; // seconds before an auto-paused step campaign is tried again

    /** @return array{enrolled:int,queued:int,stopped:int,completed:int,locked:bool} */
    public static function run(int $budgetSeconds = 50): array
    {
        $db = Database::conn();
        $sum = ['enrolled' => 0, 'queued' => 0, 'stopped' => 0, 'completed' => 0, 'locked' => false];
        if ((int) $db->value("SELECT GET_LOCK('temailbox_autoresponders', 0)") !== 1) {
            $sum['locked'] = true;
            return $sum;
        }
        try {
            self::cleanup();
            self::enrol($sum);
            self::queueDue($sum);
        } finally {
            $db->value("SELECT RELEASE_LOCK('temailbox_autoresponders')");
        }
        return $sum;
    }

    /**
     * Make the hidden campaigns match the steps (called after every save, and by cron for sequences that have work).
     * Creates missing ones, refreshes subject/body from the template and the sending account.
     */
    public static function syncCampaigns(int $autoresponderId): void
    {
        $db = Database::conn();
        $ar = $db->one('SELECT * FROM autoresponders WHERE id = ?', [$autoresponderId]);
        if (!$ar) {
            return;
        }
        $steps = $db->all(
            'SELECT s.id, s.step_order, t.id AS template_id, t.subject, t.html_body, t.text_body
               FROM autoresponder_steps s JOIN templates t ON t.id = s.template_id WHERE s.autoresponder_id = ? ORDER BY s.step_order',
            [$autoresponderId]
        );
        foreach ($steps as $s) {
            $name = mb_substr('[Auto] ' . $ar['name'], 0, 130) . ' · email ' . $s['step_order'];
            $exists = $db->value('SELECT id FROM campaigns WHERE automation_step_id = ?', [$s['id']]);
            if ($exists) {
                $db->run(
                    'UPDATE campaigns SET name = ?, subject = ?, html_body = ?, text_body = ?, template_id = ?, smtp_account_id = ? WHERE id = ?',
                    [$name, $s['subject'], $s['html_body'], $s['text_body'], $s['template_id'], $ar['smtp_account_id'], $exists]
                );
                continue;
            }
            $db->run(
                "INSERT INTO campaigns (user_id, name, subject, html_body, text_body, template_id, smtp_account_id, status, timezone,
                                        batch_size, delay_seconds, track_opens, track_clicks, started_at, automation_step_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'sending', 'UTC', 50, 1, 1, 1, ?, ?)",
                [$ar['user_id'], $name, $s['subject'], $s['html_body'], $s['text_body'], $s['template_id'], $ar['smtp_account_id'], now(), $s['id']]
            );
        }
    }

    /** Stop a hidden campaign and turn it into an ordinary cancelled campaign, so its report is kept. */
    public static function detachStep(int $stepId): void
    {
        $db = Database::conn();
        $cid = $db->value('SELECT id FROM campaigns WHERE automation_step_id = ?', [$stepId]);
        if ($cid) {
            CampaignService::cancel((int) $cid);
            $db->run("UPDATE campaigns SET automation_step_id = NULL, name = CONCAT(name, ' (removed)'), status = 'cancelled' WHERE id = ?", [$cid]);
        }
    }

    /** Delete a whole autoresponder; the reports of its emails remain under Campaigns. */
    public static function remove(int $autoresponderId): void
    {
        $db = Database::conn();
        foreach ($db->all('SELECT id FROM autoresponder_steps WHERE autoresponder_id = ?', [$autoresponderId]) as $s) {
            self::detachStep((int) $s['id']);
        }
        $db->run('DELETE FROM autoresponders WHERE id = ?', [$autoresponderId]);
    }

    // ---------------------------------------------------------------------

    /** Hidden campaigns whose step was deleted (for example because the template was deleted) become ordinary cancelled ones. */
    private static function cleanup(): void
    {
        $db = Database::conn();
        $db->run(
            "UPDATE campaigns SET status = 'cancelled', automation_step_id = NULL, name = CONCAT(name, ' (removed)')
              WHERE automation_step_id IS NOT NULL AND automation_step_id NOT IN (SELECT id FROM autoresponder_steps)"
        );
        // A step campaign that paused itself (for example a wrong SMTP password) is retried every 30 minutes.
        $db->run(
            "UPDATE campaigns SET status = 'sending', last_error = NULL
              WHERE automation_step_id IS NOT NULL AND status = 'paused' AND updated_at < ?",
            [gmdate('Y-m-d H:i:s', time() - self::RETRY_PAUSED_AFTER)]
        );
    }

    private static function enrol(array &$sum): void
    {
        $db = Database::conn();
        $rows = $db->all(
            "SELECT ar.id AS ar_id, ar.user_id, m.contact_id, m.added_at
               FROM autoresponders ar
               JOIN contact_group_members m ON m.group_id = ar.trigger_group_id
               JOIN contacts c ON c.id = m.contact_id AND c.user_id = ar.user_id AND c.status = 'subscribed'
               LEFT JOIN autoresponder_progress p ON p.autoresponder_id = ar.id AND p.contact_id = m.contact_id
              WHERE ar.is_active = 1 AND p.id IS NULL AND (ar.include_existing = 1 OR m.added_at >= ar.created_at)
              LIMIT " . self::ENROL_LIMIT
        );
        $firstDelay = [];
        $blocked = [];
        foreach ($rows as $r) {
            $ar = (int) $r['ar_id'];
            $uid = (int) $r['user_id'];
            $blocked[$uid] ??= CampaignSender::blockReason(User::find($uid)) !== null;
            if ($blocked[$uid]) {
                continue;
            }
            $firstDelay[$ar] ??= $db->value('SELECT delay_hours FROM autoresponder_steps WHERE autoresponder_id = ? AND step_order = 1', [$ar]);
            if ($firstDelay[$ar] === null) {
                continue; // no steps yet
            }
            $when = AutoresponderRules::firstRun((int) strtotime($r['added_at'] . ' UTC'), (int) $firstDelay[$ar], time());
            $sum['enrolled'] += $db->run(
                "INSERT IGNORE INTO autoresponder_progress (autoresponder_id, contact_id, next_step, next_run_at, status) VALUES (?, ?, 1, ?, 'active')",
                [$ar, $r['contact_id'], gmdate('Y-m-d H:i:s', $when)]
            );
        }
    }

    private static function queueDue(array &$sum): void
    {
        $db = Database::conn();
        $due = $db->all(
            "SELECT p.id, p.autoresponder_id, p.contact_id, p.next_step, ar.user_id
               FROM autoresponder_progress p JOIN autoresponders ar ON ar.id = p.autoresponder_id
              WHERE p.status = 'active' AND p.next_run_at <= ? AND ar.is_active = 1 ORDER BY p.next_run_at LIMIT " . self::DUE_LIMIT,
            [now()]
        );
        $steps = [];     // autoresponder id => [order => ['id'=>, 'delay'=>, 'campaign'=>]]
        $synced = [];
        $blocked = [];
        foreach ($due as $p) {
            $arId = (int) $p['autoresponder_id'];
            $uid = (int) $p['user_id'];
            $blocked[$uid] ??= CampaignSender::blockReason(User::find($uid)) !== null;
            if ($blocked[$uid]) {
                continue; // try again when the account is back in good standing
            }
            if (!isset($synced[$arId])) {
                self::syncCampaigns($arId);
                $synced[$arId] = true;
                foreach ($db->all(
                    'SELECT s.id, s.step_order, s.delay_hours, c.id AS campaign_id FROM autoresponder_steps s
                       LEFT JOIN campaigns c ON c.automation_step_id = s.id WHERE s.autoresponder_id = ?',
                    [$arId]
                ) as $s) {
                    $steps[$arId][(int) $s['step_order']] = ['id' => (int) $s['id'], 'delay' => (int) $s['delay_hours'], 'campaign' => $s['campaign_id'] !== null ? (int) $s['campaign_id'] : null];
                }
            }
            $order = (int) $p['next_step'];
            $step = $steps[$arId][$order] ?? null;
            $contact = $db->one('SELECT id, email, status FROM contacts WHERE id = ? AND user_id = ?', [$p['contact_id'], $uid]);

            if (!$contact || $contact['status'] !== 'subscribed') {
                $db->run("UPDATE autoresponder_progress SET status = 'stopped' WHERE id = ? AND status = 'active'", [$p['id']]);
                $sum['stopped']++;
                continue;
            }
            if ($step === null || $step['campaign'] === null) {
                $db->run("UPDATE autoresponder_progress SET status = 'completed' WHERE id = ? AND status = 'active'", [$p['id']]);
                $sum['completed']++;
                continue;
            }
            // Advance first, guarded, then queue: a crash in between skips one email rather than sending it twice.
            $next = $steps[$arId][$order + 1] ?? null;
            $won = $next !== null
                ? $db->run("UPDATE autoresponder_progress SET next_step = ?, next_run_at = ? WHERE id = ? AND status = 'active' AND next_step = ?",
                    [$order + 1, gmdate('Y-m-d H:i:s', time() + $next['delay'] * 3600), $p['id'], $order])
                : $db->run("UPDATE autoresponder_progress SET status = 'completed' WHERE id = ? AND status = 'active' AND next_step = ?", [$p['id'], $order]);
            if ($won !== 1) {
                continue;
            }
            if ($next === null) {
                $sum['completed']++;
            }
            try {
                $db->run(
                    "INSERT INTO campaign_recipients (campaign_id, contact_id, email, tracking_id, status) VALUES (?, ?, ?, ?, 'pending')",
                    [$step['campaign'], $contact['id'], $contact['email'], bin2hex(random_bytes(16))]
                );
                $sum['queued']++;
            } catch (\Throwable $e) {
                App::logException($e);
            }
        }
    }
}
