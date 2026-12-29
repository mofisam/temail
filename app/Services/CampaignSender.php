<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Setting;
use App\Models\SmtpAccount;
use App\Models\Suppression;
use App\Models\UsageCounter;
use App\Models\User;

/**
 * Run by cron (cron/send_queue.php) every minute:
 *   1. start campaigns whose scheduled time has arrived,
 *   2. send a throttled batch for every campaign that is sending,
 *   3. complete campaigns with nothing left to send.
 *
 * Safety rules:
 *  - one run at a time (MySQL named lock), so overlapping cron runs never double-send;
 *  - a recipient is claimed ("processing") before sending; a crash mid-send is marked failed, never re-sent;
 *  - honours the SMTP account's hourly/daily limit and the plan's monthly limit;
 *  - skips anyone who unsubscribed/bounced after the campaign started.
 */
final class CampaignSender
{
    private const STALE_MINUTES = 20;
    private const MAX_CONSECUTIVE_REJECTIONS = 5;

    /** @return array{sent:int,failed:int,bounced:int,skipped:int,started:int,completed:int,locked:bool} */
    public static function run(int $budgetSeconds = 50): array
    {
        $db = Database::conn();
        $sum = ['sent' => 0, 'failed' => 0, 'bounced' => 0, 'skipped' => 0, 'started' => 0, 'completed' => 0, 'locked' => false];
        if ((int) $db->value("SELECT GET_LOCK('temailbox_sender', 0)") !== 1) {
            $sum['locked'] = true;
            return $sum;
        }
        $deadline = time() + max(5, $budgetSeconds);
        try {
            self::recoverStale();
            self::promoteDue($sum);
            // Normal campaigns first; autoresponder steps only when they actually have something waiting.
            foreach ($db->all(
                "SELECT * FROM campaigns WHERE status = 'sending'
                    AND (automation_step_id IS NULL OR EXISTS (SELECT 1 FROM campaign_recipients r WHERE r.campaign_id = campaigns.id AND r.status = 'pending'))
                  ORDER BY (automation_step_id IS NOT NULL), id LIMIT 25"
            ) as $c) {
                if (time() >= $deadline) {
                    break;
                }
                self::processCampaign($c, $deadline, $sum);
            }
        } finally {
            $db->value("SELECT RELEASE_LOCK('temailbox_sender')");
        }
        return $sum;
    }

    // ---------------------------------------------------------------------

    private static function recoverStale(): void
    {
        Database::conn()->run(
            "UPDATE campaign_recipients SET status = 'failed', error_message = 'Interrupted while sending. Not retried, to avoid sending twice.'
              WHERE status = 'processing' AND next_attempt_at < ?",
            [gmdate('Y-m-d H:i:s', time() - self::STALE_MINUTES * 60)]
        );
    }

    private static function promoteDue(array &$sum): void
    {
        $db = Database::conn();
        $due = $db->all("SELECT * FROM campaigns WHERE status = 'scheduled' AND scheduled_at IS NOT NULL AND scheduled_at <= ? ORDER BY scheduled_at LIMIT 25", [now()]);
        foreach ($due as $c) {
            $block = self::blockReason(User::find((int) $c['user_id']));
            if ($block !== null) {
                self::note($c, $block);
                continue;
            }
            if (CampaignService::start($c)) {
                $sum['started']++;
            }
        }
    }

    /** Why this account may not send right now, or null when it may. */
    public static function blockReason(?array $owner): ?string
    {
        if (!$owner) {
            return 'The account no longer exists.';
        }
        if ($owner['status'] !== 'active') {
            return 'The account is suspended.';
        }
        $lic = LicenseService::check($owner);
        return $lic['valid'] ? null : 'License problem: ' . $lic['reason'];
    }

    private static function processCampaign(array $c, int $deadline, array &$sum): void
    {
        $db = Database::conn();
        $accountId = (int) $c['user_id'];
        $owner = User::find($accountId);
        if (($block = self::blockReason($owner)) !== null) {
            self::note($c, $block);
            return;
        }
        $lic = LicenseService::check($owner);
        $monthlyLimit = $lic['admin'] ? null : (int) ($lic['plan']['max_emails_month'] ?? 0);

        $acct = SmtpAccount::find((int) $c['smtp_account_id']);
        if (!$acct || (int) $acct['user_id'] !== $accountId) {
            self::pause($c, 'The sending (SMTP) account for this campaign no longer exists.');
            return;
        }
        $base = rtrim((string) Setting::get('base_url', ''), '/');
        if ($base === '') {
            self::pause($c, 'The site address is not set (system setting base_url), so tracking and unsubscribe links cannot be built.');
            return;
        }

        // Too many bounces or spam complaints: stop before the sender's reputation is damaged.
        $stat = $db->one(
            "SELECT COUNT(*) AS sent, SUM(status = 'bounced_hard') AS hard, SUM(status = 'complained') AS spam
               FROM campaign_recipients WHERE campaign_id = ? AND status IN ('sent','delivered','bounced_soft','bounced_hard','complained')",
            [$c['id']]
        );
        $why = DeliveryGuard::pauseReason((int) ($stat['sent'] ?? 0), (int) ($stat['hard'] ?? 0), (int) ($stat['spam'] ?? 0));
        if ($why === 'bounce') {
            self::pause($c, 'Paused automatically: 10% or more of the addresses bounced. Clean your list (remove invalid addresses), then resume.');
            return;
        }
        if ($why === 'complaint') {
            self::pause($c, 'Paused automatically: recipients are marking this campaign as spam. Check who you are sending to, then resume.');
            return;
        }

        $lim = DeliveryGuard::limits((int) $acct['daily_limit'], (int) $acct['hourly_limit'], $acct['warmup_started_at'] ?? null, time());
        $quota = CampaignRules::quota(
            (int) $c['batch_size'],
            $lim['hourly'], self::sentSince((int) $acct['id'], 3600),
            $lim['daily'], self::sentSince((int) $acct['id'], 86400)
        );
        if ($quota <= 0) {
            self::note($c, $lim['active']
                ? 'Waiting: this new sending account is warming up, so today\'s limit is lower. Sending continues automatically.'
                : 'Waiting: the SMTP account reached its hourly or daily limit. Sending continues automatically.');
            return;
        }

        $rows = $db->all(
            "SELECT r.*, ct.first_name, ct.last_name, ct.phone, ct.company, ct.custom_fields, ct.status AS contact_status
               FROM campaign_recipients r LEFT JOIN contacts ct ON ct.id = r.contact_id
              WHERE r.campaign_id = ? AND r.status = 'pending' AND (r.next_attempt_at IS NULL OR r.next_attempt_at <= ?)
              ORDER BY r.id LIMIT ?",
            [$c['id'], now(), $quota]
        );
        if (!$rows) {
            if (CampaignService::finishIfDone($c)) {
                $sum['completed']++;
            }
            return;
        }

        // Drop anyone who unsubscribed, bounced or was suppressed since the campaign started.
        $suppressed = Suppression::lookup($accountId, array_column($rows, 'email'));
        $todo = [];
        foreach ($rows as $r) {
            if (isset($suppressed[$r['email']]) || ($r['contact_status'] !== null && $r['contact_status'] !== 'subscribed')) {
                $db->run("UPDATE campaign_recipients SET status = 'skipped', error_message = 'No longer subscribed' WHERE id = ?", [$r['id']]);
                $sum['skipped']++;
            } else {
                $todo[] = $r;
            }
        }
        if (!$todo) {
            return;
        }
        $ids = array_map(static fn($r) => (int) $r['id'], $todo);
        self::claim($ids);

        $linkIds = [];
        foreach ($db->all('SELECT id, url FROM tracked_links WHERE campaign_id = ?', [$c['id']]) as $l) {
            $linkIds[$l['url']] = (int) $l['id'];
        }

        [$files, $missing] = AttachmentService::forSending($accountId, (int) $c['id']);
        if ($missing) {
            self::release($ids, 0);
            self::pause($c, 'An attached file is missing from the server (' . implode(', ', $missing) . '). Edit the campaign, attach it again, then resume.');
            return;
        }

        try {
            $client = Mailer::connect($acct, 20);
        } catch (SmtpException $e) {
            $kind = CampaignRules::classify(null, (int) $e->getCode(), $e->getMessage());
            if ($kind === 'auth') {
                self::release($ids, 0);
                self::pause($c, 'The mail server refused the login: ' . $e->getMessage() . ' Fix the SMTP account, then resume the campaign.');
            } else {
                self::release($ids, 5);
                self::note($c, 'Could not reach the mail server (will retry): ' . mb_substr($e->getMessage(), 0, 300));
            }
            return;
        }

        $rejections = 0;
        $sentNow = 0;
        $delay = max(0, (int) $c['delay_seconds']);
        $last = count($todo) - 1;
        try {
            foreach ($todo as $i => $r) {
                $rest = array_slice($ids, $i); // this recipient and everyone after it

                if (time() >= $deadline) {
                    self::release($rest, 0);
                    break;
                }
                if (!UsageCounter::consume($accountId, $monthlyLimit)) {
                    self::release($rest, 0);
                    self::pause($c, 'The monthly email limit of your plan has been reached. Resume the campaign next month or upgrade the plan.');
                    break;
                }

                try {
                    [$messageId, $raw] = MessageBuilder::build(['subject' => AbTest::subjectFor($c, (string) ($r['variant'] ?? 'a'))] + $c, $acct, $r, (string) $r['tracking_id'], $linkIds, $base, $files);
                    $reply = $client->send((string) $acct['from_email'], (string) $r['email'], $raw);
                    $db->run(
                        "UPDATE campaign_recipients SET status = 'sent', sent_at = ?, message_id = ?, smtp_response = ?, attempts = attempts + 1,
                                error_message = NULL, next_attempt_at = NULL WHERE id = ?",
                        [now(), $messageId, mb_substr($reply, 0, 500), $r['id']]
                    );
                    if ($r['contact_id'] !== null) {
                        $db->run('UPDATE contacts SET last_emailed_at = ? WHERE id = ?', [now(), $r['contact_id']]);
                    }
                    self::event($r, (int) $c['id'], 'sent', null);
                    $sum['sent']++;
                    $sentNow++;
                    $rejections = 0;
                } catch (SmtpException $e) {
                    UsageCounter::refund($accountId);
                    $kind = CampaignRules::classify($e->stage, (int) $e->getCode(), $e->getMessage());
                    $msg = mb_substr($e->getMessage(), 0, 480);

                    if ($kind === 'auth') {
                        self::release($rest, 0);
                        self::pause($c, 'The mail server rejected the sender: ' . $msg . ' Fix the SMTP account, then resume the campaign.');
                        break;
                    }
                    if ($kind === 'connection') {
                        self::retryOrFail($r, $msg, $sum);
                        self::release(array_slice($ids, $i + 1), 5);
                        break;
                    }
                    if ($kind === 'hard_bounce') {
                        self::hardBounce($c, $r, $msg);
                        $sum['bounced']++;
                        $rejections = 0;
                    } elseif ($kind === 'permanent') {
                        $db->run("UPDATE campaign_recipients SET status = 'failed', attempts = attempts + 1, error_message = ? WHERE id = ?", [$msg, $r['id']]);
                        $sum['failed']++;
                        $rejections++;
                    } else { // temporary
                        self::retryOrFail($r, $msg, $sum);
                        $rejections = 0;
                    }

                    if ($rejections >= self::MAX_CONSECUTIVE_REJECTIONS) {
                        self::release(array_slice($ids, $i + 1), 0);
                        self::pause($c, self::MAX_CONSECUTIVE_REJECTIONS . ' messages in a row were refused by the mail server (' . $msg . '). Check the SMTP account and the message content, then resume.');
                        break;
                    }
                    try {
                        $client->reset(); // clear the failed transaction before the next recipient
                    } catch (SmtpException) {
                        self::release(array_slice($ids, $i + 1), 1);
                        break;
                    }
                } catch (\Throwable $e) { // our own bug while building a message: fail that one, keep going
                    UsageCounter::refund($accountId);
                    $db->run("UPDATE campaign_recipients SET status = 'failed', attempts = attempts + 1, error_message = ? WHERE id = ?",
                        ['Could not build the message: ' . mb_substr($e->getMessage(), 0, 400), $r['id']]);
                    $sum['failed']++;
                    App::logException($e);
                }

                if ($delay > 0 && $i < $last) {
                    usleep($delay * 1_000_000);
                }
            }
        } finally {
            $client->close();
        }

        if ($sentNow > 0) {
            $db->run("UPDATE campaigns SET last_error = NULL WHERE id = ? AND status = 'sending' AND last_error LIKE 'Waiting:%'", [$c['id']]);
        }
        if (CampaignService::finishIfDone($c)) {
            $sum['completed']++;
        }
    }

    // ---------------------------------------------------------------------

    private static function sentSince(int $smtpAccountId, int $seconds): int
    {
        return (int) Database::conn()->value(
            'SELECT COUNT(*) FROM campaign_recipients r JOIN campaigns k ON k.id = r.campaign_id WHERE k.smtp_account_id = ? AND r.sent_at > ?',
            [$smtpAccountId, gmdate('Y-m-d H:i:s', time() - $seconds)]
        );
    }

    /** @param int[] $ids */
    private static function claim(array $ids): void
    {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        Database::conn()->run(
            "UPDATE campaign_recipients SET status = 'processing', next_attempt_at = ? WHERE status = 'pending' AND id IN ({$marks})",
            array_merge([now()], $ids)
        );
    }

    /** Put claimed-but-unsent recipients back in the queue. @param int[] $ids */
    private static function release(array $ids, int $delayMinutes): void
    {
        if (!$ids) {
            return;
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $when = $delayMinutes > 0 ? gmdate('Y-m-d H:i:s', time() + $delayMinutes * 60) : null;
        Database::conn()->run(
            "UPDATE campaign_recipients SET status = 'pending', next_attempt_at = ? WHERE status = 'processing' AND id IN ({$marks})",
            array_merge([$when], $ids)
        );
    }

    private static function retryOrFail(array $r, string $msg, array &$sum): void
    {
        $db = Database::conn();
        $attempts = (int) $r['attempts'] + 1;
        if ($attempts >= CampaignRules::MAX_ATTEMPTS) {
            $db->run("UPDATE campaign_recipients SET status = 'failed', attempts = ?, error_message = ? WHERE id = ?", [$attempts, 'Gave up after ' . $attempts . ' attempts: ' . $msg, $r['id']]);
            $sum['failed']++;
            return;
        }
        $db->run(
            "UPDATE campaign_recipients SET status = 'pending', attempts = ?, error_message = ?, next_attempt_at = ? WHERE id = ?",
            [$attempts, $msg, gmdate('Y-m-d H:i:s', time() + CampaignRules::retryDelayMinutes($attempts) * 60), $r['id']]
        );
    }

    private static function hardBounce(array $c, array $r, string $msg): void
    {
        $db = Database::conn();
        $db->run("UPDATE campaign_recipients SET status = 'bounced_hard', attempts = attempts + 1, error_message = ?, smtp_response = ? WHERE id = ?", [$msg, $msg, $r['id']]);
        Suppression::add((int) $c['user_id'], (string) $r['email'], 'hard_bounce');
        if ($r['contact_id'] !== null) {
            $db->run("UPDATE contacts SET bounce_count = bounce_count + 1, status = IF(status = 'subscribed', 'bounced', status) WHERE id = ? AND user_id = ?", [$r['contact_id'], $c['user_id']]);
        }
        self::event($r, (int) $c['id'], 'bounce_hard', $msg);
    }

    private static function event(array $r, int $campaignId, string $type, ?string $detail): void
    {
        Database::conn()->run(
            'INSERT INTO email_events (recipient_id, campaign_id, event_type, detail) VALUES (?, ?, ?, ?)',
            [$r['id'], $campaignId, $type, $detail !== null ? mb_substr($detail, 0, 500) : null]
        );
    }

    private static function pause(array $c, string $why): void
    {
        Database::conn()->run("UPDATE campaigns SET status = 'paused', last_error = ? WHERE id = ? AND status = 'sending'", [mb_substr($why, 0, 500), $c['id']]);
    }

    /** Shown on the report page; only written when it changes so cron does not rewrite it every minute. */
    private static function note(array $c, string $msg): void
    {
        $msg = mb_substr($msg, 0, 500);
        Database::conn()->run('UPDATE campaigns SET last_error = ? WHERE id = ? AND (last_error IS NULL OR last_error <> ?)', [$msg, $c['id'], $msg]);
    }
}
