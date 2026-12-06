<?php
declare(strict_types=1);

namespace App\Services;

/** Turns PHP/OpenSSL's terse TLS failures into something a person can act on. */
final class TlsError
{
    /** TLS 1.2 and 1.3 explicitly; plain STREAM_CRYPTO_METHOD_TLS_CLIENT is not enough on every PHP build. */
    public static function method(): int
    {
        $m = 0;
        foreach (['STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT', 'STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT'] as $c) {
            if (defined($c)) {
                $m |= constant($c);
            }
        }
        return $m !== 0 ? $m : STREAM_CRYPTO_METHOD_TLS_CLIENT;
    }

    /** @param ?string $php the text of the PHP warning raised by the failed handshake (may be null/empty) */
    public static function explain(?string $php, string $host, bool $verified): string
    {
        $php = (string) $php;
        $base = 'Could not start a secure (TLS) session with the server.';
        if (preg_match("/did not match expected CN=`?([^'`]+)/i", $php) || stripos($php, 'peer certificate') !== false && stripos($php, 'match') !== false) {
            $cn = preg_match("/Peer certificate CN=`?([^'`]+)/i", $php, $m) ? trim($m[1]) : 'a different name';
            return "$base The server's certificate is issued for $cn, not for $host. Use $cn as the host if your provider says so, or tick \"Trust this server's certificate\" in the account settings.";
        }
        if (stripos($php, 'certificate verify failed') !== false || stripos($php, 'self signed') !== false || stripos($php, 'self-signed') !== false || stripos($php, 'unable to get local issuer') !== false) {
            return "$base The server's certificate is not trusted (self-signed or missing its chain). Tick \"Trust this server's certificate\" in the account settings if you trust this server.";
        }
        if (stripos($php, 'expired') !== false) {
            return "$base The server's certificate has expired. Ask your mail provider to renew it, or tick \"Trust this server's certificate\" if you trust this server.";
        }
        if (stripos($php, 'protocol') !== false || stripos($php, 'version') !== false || stripos($php, 'cipher') !== false || stripos($php, 'handshake failure') !== false) {
            return "$base The server and this site could not agree on a TLS version or cipher. Ask your provider which TLS version it supports.";
        }
        if (!$verified) {
            return "$base Try the other encryption option (STARTTLS on 587, SSL/TLS on 465).";
        }
        return "$base This is usually a certificate-name mismatch: try the \"Trust this server's certificate\" option in the account settings, or try the other encryption option (STARTTLS on 587, SSL/TLS on 465)."
            . ($php !== '' ? ' Details: ' . mb_substr(trim(preg_replace('/\s+/', ' ', $php) ?? ''), 0, 160) : '');
    }
}
