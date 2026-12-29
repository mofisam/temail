<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Models\Mailbox;
use App\Models\Suppression;
use App\Models\User;

/**
 * Pulls new mail from the account's IMAP mailboxes:
 *  - purpose "inbox"   -> stored in the Inbox
 *  - purpose "bounces" -> only scanned for non-delivery reports (never stored)
 *  - purpose "both"    -> bounce reports are applied and filed in Archive (read); everything else lands in the Inbox
 * Read-only on the server: nothing is deleted or flagged there.
 */
final class MailSync
{
    private const FIRST_SYNC_LIMIT = 50;   // do not import years of history on the first run
    private const PER_RUN_LIMIT = 100;     // per mailbox, per run
    private const MAX_BODY = 1000000;
    /** Largest message we download: a 10 MB attachment is about 13.4 MB once encoded. */
    private const MAX_FETCH = 14000000;

    /** Cron entry: every active IMAP mailbox of every account in good standing. @return array{mailboxes:int,stored:int,bounces:int,errors:int,locked:bool} */
    public static function syncAll(int $budgetSeconds): array
    {
        $db = Database::conn();
        $sum = ['mailboxes' => 0, 'stored' => 0, 'bounces' => 0, 'errors' => 0, 'locked' => false];
        if ((int) $db->value("SELECT GET_LOCK('temailbox_fetch', 0)") !== 1) {
            $sum['locked'] = true;
            return $sum;
        }
        $deadline = time() + max(5, $budgetSeconds);
        try {
            // Least recently synced first, so one slow mailbox cannot starve the others.
            $boxes = $db->all("SELECT * FROM mailboxes WHERE is_active = 1 AND protocol = 'imap' ORDER BY (last_sync_at IS NULL) DESC, last_sync_at ASC LIMIT 200");
            foreach ($boxes as $mb) {
                if (time() >= $deadline) {
                    break;
                }
                if (CampaignSender::blockReason(User::find((int) $mb['user_id'])) !== null) {
                    continue;
                }
                $r = self::syncMailbox($mb, $deadline);
                $sum['mailboxes']++;
                $sum['stored'] += $r['stored'];
                $sum['bounces'] += $r['bounces'];
                $sum['errors'] += $r['error'] !== null ? 1 : 0;
            }
        } finally {
            $db->value("SELECT RELEASE_LOCK('temailbox_fetch')");
        }
        return $sum;
    }

    /** "Sync now" button: this account's mailboxes only. @return array{stored:int,bounces:int,errors:string[]} */
    public static function syncAccount(int $accountId, int $budgetSeconds = 40): array
    {
        $deadline = time() + $budgetSeconds;
        $out = ['stored' => 0, 'bounces' => 0, 'errors' => []];
        foreach (Mailbox::where(['user_id' => $accountId, 'is_active' => 1, 'protocol' => 'imap'], 'id ASC') as $mb) {
            if (time() >= $deadline) {
                break;
            }
            $r = self::syncMailbox($mb, $deadline);
            $out['stored'] += $r['stored'];
            $out['bounces'] += $r['bounces'];
            if ($r['error'] !== null) {
                $out['errors'][] = $mb['label'] . ': ' . $r['error'];
            }
        }
        return $out;
    }

    /** @return array{stored:int,bounces:int,error:?string} */
    public static function syncMailbox(array $mb, int $deadline): array
    {
        $res = ['stored' => 0, 'bounces' => 0, 'error' => null];
        $id = (int) $mb['id'];
        $imap = null;
        self::allowMemory();
        try {
            $pass = Crypto::decrypt((string) $mb['password_enc']);
            if ($pass === null) {
                throw new \RuntimeException('The saved password could not be read. Edit the mailbox and enter it again.');
            }
            if (($err = NetGuard::hostError((string) $mb['host'])) !== null) {
                throw new \RuntimeException($err);
            }
            $imap = new ImapClient((string) $mb['host'], (int) $mb['port'], (string) $mb['encryption'], 20, Config::get('smtp_verify_peer', true) !== false && (int) ($mb['verify_cert'] ?? 1) === 1);
            $imap->connect();
            $imap->login((string) $mb['username'], $pass);
            $imap->select('INBOX');

            $last = (int) $mb['last_uid'];
            $validity = $imap->uidValidity();
            if ($mb['uid_validity'] !== null && (int) $mb['uid_validity'] !== $validity && $validity > 0) {
                // The server renumbered the mailbox: old UIDs are meaningless. Keep stored mail, free the keys.
                Database::conn()->run('UPDATE inbox_messages SET imap_uid = NULL WHERE mailbox_id = ?', [$id]);
                $last = 0;
            }
            $uids = $imap->uidsAfter($last);
            $uids = $last === 0 ? array_slice($uids, -self::FIRST_SYNC_LIMIT) : array_slice($uids, 0, self::PER_RUN_LIMIT);

            foreach ($uids as $uid) {
                if (time() >= $deadline) {
                    break;
                }
                $raw = $imap->fetch($uid, self::MAX_FETCH);
                if ($raw !== null && $raw !== '') {
                    try {
                        $parsed = MailParser::parse($raw);
                        if (strlen($raw) >= self::MAX_FETCH) { // cut off by the size cap: attachment bytes cannot be trusted
                            foreach ($parsed['attachments'] as &$att) {
                                $att['data'] = null;
                            }
                            unset($att);
                        }
                        unset($raw);
                        $kind = self::process($mb, $uid, $parsed);
                        $res['stored'] += $kind === 'stored' ? 1 : 0;
                        $res['bounces'] += $kind === 'bounce' ? 1 : 0;
                    } catch (\Throwable $e) {
                        \App\Core\App::logException($e); // one broken message must not block the mailbox forever
                    }
                }
                $last = $uid;
                Database::conn()->run('UPDATE mailboxes SET last_uid = ?, uid_validity = ? WHERE id = ?', [$last, $validity ?: null, $id]);
            }
            if (!$uids) {
                Database::conn()->run('UPDATE mailboxes SET uid_validity = ? WHERE id = ?', [$validity ?: null, $id]);
            }
            Mailbox::update($id, ['last_sync_at' => now(), 'last_error' => null]);
        } catch (\RuntimeException $e) {
            $res['error'] = $e->getMessage();
            Mailbox::update($id, ['last_sync_at' => now(), 'last_error' => mb_substr($e->getMessage(), 0, 250)]);
        } finally {
            $imap?->close();
        }
        return $res;
    }

    /** Messages with attachments need room to be decoded; raise the limit for this run only when it is lower than 256 MB. */
    private static function allowMemory(): void
    {
        $v = trim((string) ini_get('memory_limit'));
        if ($v === '-1' || $v === '') {
            return;
        }
        $n = (int) $v;
        $bytes = match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
        if ($bytes < 268435456) {
            @ini_set('memory_limit', '256M');
        }
    }

    /** @return string "bounce" | "stored" | "ignored" */
    private static function process(array $mb, int $uid, array $m): string
    {
        $accountId = (int) $mb['user_id'];
        $purpose = (string) $mb['purpose'];
        $bounce = $purpose !== 'inbox' ? BounceParser::analyse($m) : null;
        $applied = false;
        if ($bounce !== null) {
            $applied = self::applyBounce($accountId, $bounce);
        }
        if ($purpose === 'bounces') {
            return $bounce !== null && $applied ? 'bounce' : 'ignored';
        }

        $refs = array_values(array_filter(array_merge($m['references'], $m['in_reply_to'] ? [$m['in_reply_to']] : [])));
        $root = $m['references'][0] ?? $m['in_reply_to'] ?? $m['message_id']
            ?? ('s:' . strtolower(preg_replace('/^((re|fwd?|aw):\s*)+/i', '', $m['subject']) ?? '') . '|' . $m['from_email']);
        $isBounce = $bounce !== null;

        $inserted = Database::conn()->run(
            'INSERT IGNORE INTO inbox_messages
               (user_id, mailbox_id, imap_uid, message_id, in_reply_to, thread_key, from_name, from_email, to_emails, cc_emails, subject,
                body_html, body_text, folder, is_read, has_attachments, related_campaign_id, received_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $accountId, (int) $mb['id'], $uid, $m['message_id'], $m['in_reply_to'], sha1((string) $root),
                $m['from_name'] !== '' ? $m['from_name'] : null, $m['from_email'] !== '' ? $m['from_email'] : 'unknown@invalid',
                mb_substr(implode(', ', $m['to']), 0, 2000), mb_substr(implode(', ', $m['cc']), 0, 2000),
                $m['subject'] !== '' ? $m['subject'] : null,
                $m['html'] !== '' ? mb_substr($m['html'], 0, self::MAX_BODY) : null,
                $m['text'] !== '' ? mb_substr($m['text'], 0, self::MAX_BODY) : null,
                $isBounce ? 'archive' : 'inbox', $isBounce ? 1 : 0, $m['has_attachments'] ? 1 : 0,
                $isBounce ? null : self::relatedCampaign($accountId, $refs), $m['date'],
            ]
        );
        if ($inserted === 1 && !$isBounce && $m['attachments']) {
            AttachmentService::storeInbound($accountId, Database::conn()->insertId(), $m['attachments']);
        }
        return $isBounce && $applied ? 'bounce' : 'stored';
    }

    /** @param string[] $messageIds @return ?int the campaign this message replies to */
    private static function relatedCampaign(int $accountId, array $messageIds): ?int
    {
        $messageIds = array_slice(array_values(array_unique($messageIds)), 0, 10);
        if (!$messageIds) {
            return null;
        }
        $marks = implode(',', array_fill(0, count($messageIds), '?'));
        $v = Database::conn()->value(
            "SELECT r.campaign_id FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id
              WHERE c.user_id = ? AND r.message_id IN ({$marks}) LIMIT 1",
            array_merge([$accountId], $messageIds)
        );
        return $v !== null && $v !== false ? (int) $v : null;
    }

    /**
     * Match a parsed bounce to the recipient we sent to and record it.
     * Hard bounce -> recipient bounced, contact bounced, address suppressed.
     * Soft bounce -> recorded; the third soft bounce for one address is treated as hard.
     * @param array{kind:string,email:?string,message_id:?string,status:?string,reason:string} $b
     * @return bool whether a recipient was found
     */
    public static function applyBounce(int $accountId, array $b): bool
    {
        $db = Database::conn();
        $r = null;
        if ($b['message_id'] !== null) {
            $r = $db->one(
                'SELECT r.id, r.campaign_id, r.contact_id, r.email, r.status FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id
                  WHERE c.user_id = ? AND r.message_id = ? LIMIT 1',
                [$accountId, $b['message_id']]
            );
        }
        if (!$r && $b['email'] !== null) {
            $r = $db->one(
                "SELECT r.id, r.campaign_id, r.contact_id, r.email, r.status FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id
                  WHERE c.user_id = ? AND r.email = ? AND r.status IN ('sent','delivered') AND r.sent_at > ? ORDER BY r.id DESC LIMIT 1",
                [$accountId, $b['email'], gmdate('Y-m-d H:i:s', time() - 7 * 86400)]
            );
        }
        if (!$r) {
            return false;
        }
        if (!in_array($r['status'], ['sent', 'delivered', 'bounced_soft'], true)) {
            return true; // already handled (or never sent): do not double count
        }
        if ($b['kind'] === 'complaint') {
            $db->run("UPDATE campaign_recipients SET status = 'complained', error_message = ? WHERE id = ?", [mb_substr($b['reason'], 0, 500), $r['id']]);
            $db->run('INSERT INTO email_events (recipient_id, campaign_id, event_type, detail) VALUES (?, ?, ?, ?)', [$r['id'], $r['campaign_id'], 'complaint', mb_substr($b['reason'], 0, 500)]);
            Suppression::add($accountId, (string) $r['email'], 'complaint');
            if ($r['contact_id'] !== null) {
                $db->run("UPDATE contacts SET status = 'complained' WHERE id = ? AND user_id = ?", [$r['contact_id'], $accountId]);
            }
            return true;
        }
        $hard = $b['kind'] === 'hard';
        $detail = trim(($b['status'] ? $b['status'] . ' ' : '') . $b['reason']);

        if (!$hard) {
            $soft = (int) $db->value(
                "SELECT COUNT(*) FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id WHERE c.user_id = ? AND r.email = ? AND r.status = 'bounced_soft'",
                [$accountId, $r['email']]
            );
            $hard = $soft + 1 >= 3; // repeated soft bounces: the address is effectively dead
        }
        $db->run(
            'UPDATE campaign_recipients SET status = ?, error_message = ?, smtp_response = ? WHERE id = ?',
            [$hard ? 'bounced_hard' : 'bounced_soft', mb_substr('Bounced: ' . $b['reason'], 0, 500), mb_substr($detail, 0, 500), $r['id']]
        );
        $db->run(
            'INSERT INTO email_events (recipient_id, campaign_id, event_type, detail) VALUES (?, ?, ?, ?)',
            [$r['id'], $r['campaign_id'], $hard ? 'bounce_hard' : 'bounce_soft', mb_substr($detail, 0, 500)]
        );
        if ($hard) {
            Suppression::add($accountId, (string) $r['email'], 'hard_bounce');
            if ($r['contact_id'] !== null) {
                $db->run("UPDATE contacts SET status = 'bounced' WHERE id = ? AND user_id = ? AND status = 'subscribed'", [$r['contact_id'], $accountId]);
            }
        }
        return true;
    }
}
