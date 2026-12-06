<?php
declare(strict_types=1);

namespace App\Services;

/** Two-step sign-in codes (RFC 6238, the kind Google Authenticator, Authy and 1Password make) and one-time recovery codes. Pure: no database. */
final class Totp
{
    private const ALPHA = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public const PERIOD = 30;

    public static function newSecret(): string
    {
        return self::base32(random_bytes(20));
    }

    public static function base32(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHA[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function unbase32(string $s): ?string
    {
        $s = strtoupper(str_replace([' ', '-', '='], '', $s));
        if ($s === '' || strspn($s, self::ALPHA) !== strlen($s)) {
            return null;
        }
        $bits = '';
        foreach (str_split($s) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHA, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    /** The code for one 30-second step. */
    public static function code(string $secretBase32, int $step, int $digits = 6): string
    {
        $key = self::unbase32($secretBase32) ?? '';
        $h = hash_hmac('sha1', pack('J', $step), $key, true);
        $o = ord($h[19]) & 0x0f;
        $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
        return str_pad((string) ($n % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Check a typed code, allowing one step either side for clock drift. A step already used (or older) is refused,
     * so a code seen over someone's shoulder cannot be replayed.
     * @return ?int the matched step (store it as the last used), or null
     */
    public static function verify(string $secretBase32, string $typed, int $now, ?int $lastStep = null): ?int
    {
        $typed = preg_replace('/\s+/', '', $typed) ?? '';
        if (!preg_match('/^\d{6}$/', $typed)) {
            return null;
        }
        $cur = intdiv($now, self::PERIOD);
        foreach ([0, -1, 1] as $d) {
            $step = $cur + $d;
            if ($lastStep !== null && $step <= $lastStep) {
                continue;
            }
            if (hash_equals(self::code($secretBase32, $step), $typed)) {
                return $step;
            }
        }
        return null;
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    /** @return string[] plain codes like "k3f9-x2m7"; show them once, store only their hashes */
    public static function recoveryCodes(int $n = 8): array
    {
        $alpha = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $c = '';
            for ($j = 0; $j < 8; $j++) {
                $c .= $alpha[random_int(0, strlen($alpha) - 1)];
            }
            $out[] = substr($c, 0, 4) . '-' . substr($c, 4);
        }
        return $out;
    }

    public static function normalizeRecovery(string $s): string
    {
        return strtolower(preg_replace('/[^a-z0-9]/i', '', $s) ?? '');
    }

    public static function hashRecovery(string $code): string
    {
        return hash('sha256', self::normalizeRecovery($code));
    }

    /**
     * Use up a recovery code.
     * @param string[] $hashes stored hashes
     * @return ?array the remaining hashes when the code matched, null when it did not
     */
    public static function useRecovery(array $hashes, string $typed): ?array
    {
        if (strlen(self::normalizeRecovery($typed)) !== 8) {
            return null;
        }
        $h = self::hashRecovery($typed);
        foreach ($hashes as $i => $stored) {
            if (hash_equals((string) $stored, $h)) {
                unset($hashes[$i]);
                return array_values($hashes);
            }
        }
        return null;
    }
}
