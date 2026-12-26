<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Campaign;

/** Campaign lifecycle: audience, starting (building the recipient queue), repeating, cancelling. */
final class CampaignService
{
    /**
     * FROM/WHERE text and values for "subscribed, not suppressed, in one of these groups, and matching the segment (if any)".
     * @param ?array $segment a row from Segment::owned()
     * @return array{0:string,1:array<int,mixed>}
     */
    public static function audienceSql(int $accountId, array $groupIds, ?array $segment): array
    {
        $marks = implode(',', array_fill(0, count($groupIds), '?'));
        $sql = "FROM contacts c
              WHERE c.user_id = ? AND c.status = 'subscribed'
                AND EXISTS (SELECT 1 FROM contact_group_members m WHERE m.contact_id = c.id AND m.group_id IN ({$marks}))
                AND NOT EXISTS (SELECT 1 FROM suppression_list s WHERE s.user_id = c.user_id AND s.email = c.email)";
        $params = array_merge([$accountId], $groupIds);
        if ($segment !== null) {
            [$frag, $p] = SegmentRules::toSql((array) $segment['conditions'], (string) $segment['match_type'], time());
            $sql .= ' AND ' . $frag;
            $params = array_merge($params, $p);
        }
        return [$sql, $params];
    }

    /** Contacts that would receive a campaign sent to these groups (narrowed by the segment) right now. */
    public static function audienceCount(int $accountId, array $groupIds, ?array $segment = null): int
    {
        if (!$groupIds) {
            return 0;
        }
        [$sql, $params] = self::audienceSql($accountId, $groupIds, $segment);
        return (int) Database::conn()->value('SELECT COUNT(*) ' . $sql, $params);
    }

    /**
     * scheduled -> sending: freeze the audience into campaign_recipients and index the links.
     * Safe against two cron runs picking the same campaign (only one wins the status change).
     */
    public static function start(array $c): bool
    {
        $db = Database::conn();
        $db->begin();
        try {
            $won = $db->run("UPDATE campaigns SET status = 'sending', started_at = ?, last_error = NULL WHERE id = ? AND status = 'scheduled'", [now(), $c['id']]);
            if ($won !== 1) {
                $db->rollback();
                return false;
            }
            if (($c['kind'] ?? 'bulk') === 'direct') {
                // Compose already stored the people it is going to; nothing to rebuild from groups.
                $total = (int) $db->value("SELECT COUNT(*) FROM campaign_recipients WHERE campaign_id = ? AND status = 'pending'", [$c['id']]);
            } else {
                $total = self::queueRecipients((int) $c['id'], (int) $c['user_id'], Campaign::groupIds((int) $c['id']), !empty($c['segment_id']) ? \App\Models\Segment::owned((int) $c['segment_id'], (int) $c['user_id']) : null);
            }
            self::indexLinks((int) $c['id'], (string) $c['html_body']);

            if ($total === 0) {
                $db->run("UPDATE campaigns SET status = 'failed', total_recipients = 0, last_error = ? WHERE id = ?",
                    [($c['kind'] ?? 'bulk') === 'direct' ? 'Nobody to send to.' : 'Nobody to send to: the selected groups have no subscribed contacts that match (or everyone is unsubscribed/bounced).', $c['id']]);
            } else {
                $db->run('UPDATE campaigns SET total_recipients = ? WHERE id = ?', [$total, $c['id']]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
        return true;
    }

    /** @param int[] $groupIds @return int number of recipients queued */
    private static function queueRecipients(int $campaignId, int $accountId, array $groupIds, ?array $segment = null): int
    {
        if (!$groupIds) {
            return 0;
        }
        $db = Database::conn();
        [$from, $params] = self::audienceSql($accountId, $groupIds, $segment);
        $rows = $db->all('SELECT c.id, c.email ' . $from . ' ORDER BY c.id', $params);
        foreach (array_chunk($rows, 500) as $chunk) {
            $vals = [];
            $params = [];
            foreach ($chunk as $r) {
                $vals[] = "(?, ?, ?, ?, ?, 'pending')";
                $tid = bin2hex(random_bytes(16));
                array_push($params, $campaignId, (int) $r['id'], $r['email'], $tid, AbTest::variantFor($tid));
            }
            $db->run('INSERT INTO campaign_recipients (campaign_id, contact_id, email, tracking_id, variant, status) VALUES ' . implode(',', $vals), $params);
        }
        return count($rows);
    }

    private static function indexLinks(int $campaignId, string $html): void
    {
        $db = Database::conn();
        $db->run('DELETE FROM tracked_links WHERE campaign_id = ?', [$campaignId]);
        foreach (LinkTracker::extract($html) as $url) {
            $db->run('INSERT INTO tracked_links (campaign_id, url) VALUES (?, ?)', [$campaignId, $url]);
        }
    }

    /** All pending messages become "skipped" and the campaign is cancelled. */
    public static function cancel(int $campaignId): void
    {
        $db = Database::conn();
        $db->begin();
        $db->run("UPDATE campaign_recipients SET status = 'skipped', error_message = 'Campaign cancelled' WHERE campaign_id = ? AND status IN ('pending','processing')", [$campaignId]);
        $db->run("UPDATE campaigns SET status = 'cancelled', completed_at = ?, last_error = NULL WHERE id = ? AND status IN ('scheduled','sending','paused')", [now(), $campaignId]);
        $db->commit();
    }

    /** sending -> completed once nothing is left to send; schedules the next run of a repeating campaign. */
    public static function finishIfDone(array $c): bool
    {
        if (($c['automation_step_id'] ?? null) !== null) {
            return false; // an autoresponder step stays open and sends whenever someone becomes due
        }
        $db = Database::conn();
        $left = (int) $db->value("SELECT COUNT(*) FROM campaign_recipients WHERE campaign_id = ? AND status IN ('pending','processing')", [$c['id']]);
        if ($left > 0) {
            return false;
        }
        $won = $db->run("UPDATE campaigns SET status = 'completed', completed_at = ?, last_error = NULL WHERE id = ? AND status = 'sending'", [now(), $c['id']]);
        if ($won === 1 && $c['repeat_rule'] !== 'none') {
            self::scheduleRepeat($c);
        }
        return $won === 1;
    }

    /** Each run of a repeating campaign is its own campaign, so every run keeps its own report. */
    private static function scheduleRepeat(array $c): void
    {
        $from = $c['scheduled_at'] ?: now();
        $next = CampaignRules::nextRun((string) $c['repeat_rule'], (string) $from, (string) $c['timezone']);
        // Never schedule in the past (e.g. the server was off for days): jump forward to the next future slot.
        $guard = 0;
        while ($next !== null && $next <= now() && $guard++ < 400) {
            $next = CampaignRules::nextRun((string) $c['repeat_rule'], $next, (string) $c['timezone']);
        }
        if ($next === null || ($c['repeat_until'] !== null && $next > $c['repeat_until'])) {
            return;
        }
        $db = Database::conn();
        $db->begin();
        $new = Campaign::insert([
            'user_id' => $c['user_id'], 'name' => $c['name'], 'subject' => $c['subject'], 'subject_b' => $c['subject_b'] ?? null, 'html_body' => $c['html_body'],
            'text_body' => $c['text_body'], 'template_id' => $c['template_id'], 'smtp_account_id' => $c['smtp_account_id'],
            'status' => 'scheduled', 'scheduled_at' => $next, 'timezone' => $c['timezone'],
            'repeat_rule' => $c['repeat_rule'], 'repeat_until' => $c['repeat_until'],
            'batch_size' => $c['batch_size'], 'delay_seconds' => $c['delay_seconds'],
            'track_opens' => $c['track_opens'], 'track_clicks' => $c['track_clicks'], 'segment_id' => $c['segment_id'] ?? null,
        ]);
        Campaign::saveGroups($new, Campaign::groupIds((int) $c['id']));
        $db->commit();
    }
}
