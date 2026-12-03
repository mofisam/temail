<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Stateless, signed link token for double opt-in: "<payload>.<signature>".
 * The payload holds the contact id, the form id and the creation time; the signature is an HMAC with the app key,
 * so nobody can forge or edit a link, and old links expire. Pure: the key is passed in.
 */
final class ConfirmToken
{
    public const MAX_AGE = 7 * 86400;

    public static function make(int $contactId, int $formId, int $time, string $key): string
    {
        $payload = rtrim(strtr(base64_encode($contactId . '.' . $formId . '.' . $time), '+/', '-_'), '=');
        return $payload . '.' . substr(hash_hmac('sha256', 'confirm|' . $payload, $key), 0, 32);
    }

    /** @return ?array{contact_id:int,form_id:int,time:int} null when forged, malformed or expired */
    public static function verify(string $token, string $key, int $now, int $maxAge = self::MAX_AGE): ?array
    {
        if (!preg_match('/^([A-Za-z0-9_\-]{4,80})\.([a-f0-9]{32})$/', $token, $m)) {
            return null;
        }
        if (!hash_equals(substr(hash_hmac('sha256', 'confirm|' . $m[1], $key), 0, 32), $m[2])) {
            return null;
        }
        $raw = base64_decode(strtr($m[1], '-_', '+/'), true);
        if ($raw === false || !preg_match('/^(\d+)\.(\d+)\.(\d+)$/', $raw, $p)) {
            return null;
        }
        $time = (int) $p[3];
        if ($time > $now + 300 || $now - $time > $maxAge) {
            return null;
        }
        return ['contact_id' => (int) $p[1], 'form_id' => (int) $p[2], 'time' => $time];
    }
}
