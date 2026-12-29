<?php
declare(strict_types=1);

namespace App\Services;

/** Pure rules for outbound webhooks: allowed events, address checks, signing, retry timing. */
final class WebhookRules
{
    public const MAX_PER_ACCOUNT = 5;
    public const MAX_FAILURES = 12;   // after this many failures in a row the webhook is turned off
    public const BATCH = 50;          // events sent per webhook per cron run

    /** event type in email_events => label shown to the owner */
    public const EVENTS = [
        'sent'        => 'Email sent',
        'delivered'   => 'Email delivered',
        'open'        => 'Email opened',
        'click'       => 'Link clicked',
        'bounce_soft' => 'Soft bounce',
        'bounce_hard' => 'Hard bounce',
        'complaint'   => 'Spam complaint',
        'unsubscribe' => 'Unsubscribed',
    ];

    /** @return ?string error text, or null when the address is acceptable */
    public static function urlError(string $url): ?string
    {
        $url = trim($url);
        if (strlen($url) > 500) {
            return 'That address is too long.';
        }
        $p = parse_url($url);
        if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])) {
            return 'Use a full https:// address, for example https://example.com/hooks/temailbox.';
        }
        if (isset($p['user']) || isset($p['pass'])) {
            return 'Leave the user name and password out of the address.';
        }
        if (isset($p['port']) && ($p['port'] < 1 || $p['port'] > 65535)) {
            return 'That port number is not valid.';
        }
        if (isset($p['fragment'])) {
            return 'Remove the # part from the address.';
        }
        return null;
    }

    /** @param array<int,string> $picked @return array<int,string> only known event types, in a fixed order */
    public static function cleanEvents(array $picked): array
    {
        return array_values(array_filter(array_keys(self::EVENTS), static fn($e) => in_array($e, $picked, true)));
    }

    /** @return array<int,string> */
    public static function parseEvents(string $csv): array
    {
        return self::cleanEvents(array_map('trim', explode(',', $csv)));
    }

    public static function newSecret(): string
    {
        return 'whsec_' . bin2hex(random_bytes(24));
    }

    /** Header value: "t=UNIX_TIME,v1=HMAC_SHA256(secret, t . '.' . body)". */
    public static function signature(string $secret, string $body, int $time): string
    {
        return 't=' . $time . ',v1=' . hash_hmac('sha256', $time . '.' . $body, $secret);
    }

    /** What the receiving site runs. Rejects bad signatures and old requests (replay). */
    public static function verify(string $secret, string $body, string $header, int $now, int $tolerance = 300): bool
    {
        if (!preg_match('/^t=(\d{9,11}),v1=([a-f0-9]{64})$/', $header, $m)) {
            return false;
        }
        if (abs($now - (int) $m[1]) > $tolerance) {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $m[1] . '.' . $body, $secret), $m[2]);
    }

    /** Minutes to wait after the Nth failure in a row: 1, 5, 15, 60, then every 3 hours. */
    public static function backoffMinutes(int $failures): int
    {
        return match (true) {
            $failures <= 1 => 1,
            $failures === 2 => 5,
            $failures === 3 => 15,
            $failures === 4 => 60,
            default => 180,
        };
    }

    public static function shouldDisable(int $failures): bool
    {
        return $failures >= self::MAX_FAILURES;
    }

    /** A 2xx answer means the receiver has the event. Everything else (including redirects) is a failure. */
    public static function success(int $status): bool
    {
        return $status >= 200 && $status < 300;
    }

    /**
     * @param array<string,mixed> $e event row joined with campaign and recipient
     * @return array<string,mixed>
     */
    public static function payload(array $e): array
    {
        $data = [
            'campaign'  => ['id' => (int) $e['campaign_id'], 'name' => (string) ($e['campaign_name'] ?? '')],
            'recipient' => ['email' => (string) ($e['email'] ?? ''), 'contact_id' => isset($e['contact_id']) ? (int) $e['contact_id'] : null],
        ];
        if (!empty($e['link_url'])) {
            $data['link'] = ['url' => (string) $e['link_url']];
        }
        if (!empty($e['detail'])) {
            $data['detail'] = (string) $e['detail'];
        }
        return [
            'id'         => 'evt_' . (int) $e['id'],
            'type'       => (string) $e['event_type'],
            'created_at' => gmdate('c', (int) strtotime((string) $e['created_at'] . ' UTC')),
            'data'       => $data,
        ];
    }
}
