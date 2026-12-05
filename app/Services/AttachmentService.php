<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Database side of attachments: campaign files, and files received in the inbox. Files themselves live in AttachmentStore. */
final class AttachmentService
{
    // ---------------------------------------------------------------- campaigns

    /** @return array<int,array<string,mixed>> */
    public static function forCampaign(int $campaignId): array
    {
        return Database::conn()->all(
            'SELECT id, original_name, stored_name, mime_type, size_bytes FROM attachments WHERE campaign_id = ? ORDER BY id',
            [$campaignId]
        );
    }

    /** @return array{0:int,1:int} [count, total bytes] */
    public static function campaignTotals(int $campaignId): array
    {
        $r = Database::conn()->one('SELECT COUNT(*) AS n, COALESCE(SUM(size_bytes), 0) AS b FROM attachments WHERE campaign_id = ?', [$campaignId]);
        return [(int) ($r['n'] ?? 0), (int) ($r['b'] ?? 0)];
    }

    /**
     * Keep already-validated uploads for a campaign.
     * @param array<int,array{name:string,tmp:string,error:int,size:int}> $files
     * @return int how many were stored
     */
    public static function addToCampaign(int $accountId, int $campaignId, array $files): int
    {
        $n = 0;
        foreach ($files as $f) {
            $name = AttachmentRules::cleanName($f['name']);
            $mime = AttachmentStore::detectMime($f['tmp'], $name);
            $stored = AttachmentStore::storeUploaded('campaigns', $accountId, $f['tmp']);
            if ($stored === null) {
                continue;
            }
            Database::conn()->run(
                'INSERT INTO attachments (user_id, campaign_id, original_name, stored_name, mime_type, size_bytes) VALUES (?, ?, ?, ?, ?, ?)',
                [$accountId, $campaignId, $name, $stored, $mime, $f['size']]
            );
            $n++;
        }
        return $n;
    }

    /** @param int[] $ids */
    public static function removeFromCampaign(int $accountId, int $campaignId, array $ids): int
    {
        $n = 0;
        foreach (self::forCampaign($campaignId) as $a) {
            if (in_array((int) $a['id'], $ids, true)) {
                AttachmentStore::delete('campaigns', $accountId, (string) $a['stored_name']);
                Database::conn()->run('DELETE FROM attachments WHERE id = ? AND campaign_id = ?', [$a['id'], $campaignId]);
                $n++;
            }
        }
        return $n;
    }

    /** Delete files and rows. Call before deleting the campaign itself. */
    public static function deleteForCampaign(int $accountId, int $campaignId): void
    {
        foreach (self::forCampaign($campaignId) as $a) {
            AttachmentStore::delete('campaigns', $accountId, (string) $a['stored_name']);
        }
        Database::conn()->run('DELETE FROM attachments WHERE campaign_id = ?', [$campaignId]);
    }

    /** Duplicate a campaign's attachments onto another campaign. */
    public static function copyCampaign(int $accountId, int $fromId, int $toId): int
    {
        $n = 0;
        foreach (self::forCampaign($fromId) as $a) {
            $new = AttachmentStore::copy('campaigns', $accountId, (string) $a['stored_name']);
            if ($new === null) {
                continue;
            }
            Database::conn()->run(
                'INSERT INTO attachments (user_id, campaign_id, original_name, stored_name, mime_type, size_bytes) VALUES (?, ?, ?, ?, ?, ?)',
                [$accountId, $toId, $a['original_name'], $new, $a['mime_type'], $a['size_bytes']]
            );
            $n++;
        }
        return $n;
    }

    /**
     * Files to put on each outgoing message.
     * @return array{0:array<int,array{path:string,name:string,mime:string}>,1:string[]} [attachments, names of files that are missing from disk]
     */
    public static function forSending(int $accountId, int $campaignId): array
    {
        $ok = [];
        $missing = [];
        foreach (self::forCampaign($campaignId) as $a) {
            $p = AttachmentStore::path('campaigns', $accountId, (string) $a['stored_name']);
            if ($p !== null && is_file($p)) {
                $ok[] = ['path' => $p, 'name' => (string) $a['original_name'], 'mime' => (string) $a['mime_type']];
            } else {
                $missing[] = (string) $a['original_name'];
            }
        }
        return [$ok, $missing];
    }

    // ---------------------------------------------------------------- inbox

    /** @return array<int,array<string,mixed>> */
    public static function forMessage(int $messageId): array
    {
        return Database::conn()->all('SELECT id, original_name, mime_type, size_bytes, stored_name FROM inbox_attachments WHERE message_id = ? ORDER BY id', [$messageId]);
    }

    /**
     * Save the attachments of a received message. Files over the size limits are listed but not kept (stored_name = '').
     * @param array<int,array{name:string,type:string,size:int,data?:?string}> $attachments from MailParser
     */
    public static function storeInbound(int $accountId, int $messageId, array $attachments): void
    {
        $budget = AttachmentRules::MAX_INBOUND_TOTAL;
        foreach (array_slice($attachments, 0, 30) as $a) {
            $name = AttachmentRules::cleanName((string) $a['name']);
            $data = $a['data'] ?? null;
            $stored = '';
            $size = (int) $a['size'];
            if (is_string($data) && $data !== '' && strlen($data) <= AttachmentRules::MAX_INBOUND_BYTES && strlen($data) <= $budget) {
                $s = AttachmentStore::storeBytes('inbox', $accountId, $data);
                if ($s !== null) {
                    $stored = $s;
                    $size = strlen($data);
                    $budget -= $size;
                }
            }
            $type = preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', (string) $a['type']) ? strtolower((string) $a['type']) : 'application/octet-stream';
            Database::conn()->run(
                'INSERT INTO inbox_attachments (message_id, original_name, stored_name, mime_type, size_bytes) VALUES (?, ?, ?, ?, ?)',
                [$messageId, $name, $stored, mb_substr($type, 0, 100), min($size, 4294967295)]
            );
        }
    }

    /** Keep copies of the files you attached to a message you sent. @param array<int,array{name:string,tmp:string,size:int}> $files */
    public static function storeSent(int $accountId, int $messageId, array $files): int
    {
        $n = 0;
        foreach ($files as $f) {
            $name = AttachmentRules::cleanName($f['name']);
            $mime = AttachmentStore::detectMime($f['tmp'], $name);
            $stored = AttachmentStore::storeUploaded('inbox', $accountId, $f['tmp']);
            if ($stored === null) {
                continue;
            }
            Database::conn()->run(
                'INSERT INTO inbox_attachments (message_id, original_name, stored_name, mime_type, size_bytes) VALUES (?, ?, ?, ?, ?)',
                [$messageId, $name, $stored, $mime, $f['size']]
            );
            $n++;
        }
        return $n;
    }

    /** One received attachment, only if it belongs to this account. */
    public static function findInbox(int $id, int $accountId): ?array
    {
        return Database::conn()->one(
            'SELECT a.id, a.original_name, a.stored_name, a.mime_type, a.size_bytes, m.user_id
               FROM inbox_attachments a JOIN inbox_messages m ON m.id = a.message_id
              WHERE a.id = ? AND m.user_id = ?' . Senders::mailboxSql('m.mailbox_id') . ' LIMIT 1',
            [$id, $accountId]
        );
    }

    /** Remove the files of these messages (rows go with the messages). Call BEFORE deleting them. @param int[] $messageIds */
    public static function deleteInboxFiles(int $accountId, array $messageIds): void
    {
        if (!$messageIds) {
            return;
        }
        $marks = implode(',', array_fill(0, count($messageIds), '?'));
        $rows = Database::conn()->all(
            "SELECT a.stored_name FROM inbox_attachments a JOIN inbox_messages m ON m.id = a.message_id WHERE m.user_id = ? AND a.message_id IN ({$marks}) AND a.stored_name <> ''",
            array_merge([$accountId], array_values($messageIds))
        );
        foreach ($rows as $r) {
            AttachmentStore::delete('inbox', $accountId, (string) $r['stored_name']);
        }
    }

    public static function deleteMailboxFiles(int $accountId, int $mailboxId): void
    {
        $rows = Database::conn()->all(
            "SELECT a.stored_name FROM inbox_attachments a JOIN inbox_messages m ON m.id = a.message_id
              WHERE m.user_id = ? AND m.mailbox_id = ? AND a.stored_name <> ''",
            [$accountId, $mailboxId]
        );
        foreach ($rows as $r) {
            AttachmentStore::delete('inbox', $accountId, (string) $r['stored_name']);
        }
    }
}
