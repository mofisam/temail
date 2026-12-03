<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/**
 * Reversible encryption for secrets we must hand back to a mail server (SMTP/IMAP passwords).
 * AES-256-GCM with a random nonce per value; key comes from config app_key.
 * Stored format: "v1:" . base64(nonce . tag . ciphertext)
 */
final class Crypto
{
    private static function key(): string
    {
        $k = (string) Config::get('app_key', '');
        if (str_starts_with($k, 'base64:')) {
            $k = (string) base64_decode(substr($k, 7), true);
        }
        if (strlen($k) < 32) {
            throw new \RuntimeException('app_key is missing or too short (APP_KEY in .env)');
        }
        return substr(hash('sha256', $k, true), 0, 32);
    }

    /** Key for signing links (HMAC). Derived from app_key but never equal to the encryption key. */
    public static function signingKey(): string
    {
        return hash_hmac('sha256', 'mailforge-signing', self::key());
    }

    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $nonce, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed');
        }
        return 'v1:' . base64_encode($nonce . $tag . $cipher);
    }

    /** Returns null if the value is damaged or the key changed. */
    public static function decrypt(string $stored): ?string
    {
        if (!str_starts_with($stored, 'v1:')) {
            return null;
        }
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }
}
