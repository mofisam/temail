<?php
declare(strict_types=1);

namespace App\Services;

/**
 * After a failed test, looks at who really answers on the host and port: the greeting line and the certificate.
 * It never logs in and never sends a password. The certificate is read without trusting it, only to describe it.
 */
final class ServerProbe
{
    /**
     * @param string $encryption ssl | tls (STARTTLS) | none   @param string $proto smtp | imap
     * @return array{reached:bool,ip:?string,banner:?string,cert:?array{names:string[],issuer:string,valid_to:?int},error:?string}
     */
    public static function inspect(string $host, int $port, string $encryption, string $proto = 'smtp', int $timeout = 6): array
    {
        $out = ['reached' => false, 'ip' => null, 'banner' => null, 'cert' => null, 'error' => null];
        if (NetGuard::hostError($host) !== null) {
            return $out;
        }
        $out['ip'] = filter_var($host, FILTER_VALIDATE_IP) ? $host : (gethostbyname($host) ?: null);
        $ctx = stream_context_create(['ssl' => [
            'verify_peer' => false, 'verify_peer_name' => false, 'capture_peer_cert' => true, 'SNI_enabled' => true, 'peer_name' => $host,
        ]]);
        $sock = @stream_socket_client(($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            $out['error'] = $errstr !== '' ? $errstr : 'no connection';
            return $out;
        }
        $out['reached'] = true;
        stream_set_timeout($sock, $timeout);
        try {
            $out['banner'] = self::line($sock);
            if ($encryption === 'tls') {
                if ($proto === 'imap') {
                    fwrite($sock, "p1 STARTTLS\r\n");
                    self::untilTagged($sock, 'p1');
                } else {
                    fwrite($sock, "EHLO temailbox-probe\r\n");
                    self::untilFinal($sock);
                    fwrite($sock, "STARTTLS\r\n");
                    self::untilFinal($sock);
                }
                if (!@stream_socket_enable_crypto($sock, true, TlsError::method())) {
                    $out['error'] = 'could not start TLS';
                }
            }
            if ($encryption === 'ssl' || ($encryption === 'tls' && $out['error'] === null)) {
                $out['cert'] = self::describeCert($sock);
            }
        } catch (\Throwable $e) {
            $out['error'] = $e->getMessage();
        }
        @fclose($sock);
        return $out;
    }

    /** @param resource $sock */
    private static function describeCert($sock): ?array
    {
        $params = stream_context_get_params($sock);
        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        if (!$cert || !function_exists('openssl_x509_parse')) {
            return null;
        }
        $x = openssl_x509_parse($cert);
        if (!$x) {
            return null;
        }
        $names = [];
        foreach (explode(',', (string) ($x['extensions']['subjectAltName'] ?? '')) as $san) {
            if (preg_match('/DNS:\s*(\S+)/i', $san, $m)) {
                $names[] = strtolower($m[1]);
            }
        }
        if (!empty($x['subject']['CN'])) {
            $cn = strtolower((string) (is_array($x['subject']['CN']) ? $x['subject']['CN'][0] : $x['subject']['CN']));
            if (!in_array($cn, $names, true)) {
                $names[] = $cn;
            }
        }
        $iss = $x['issuer'] ?? [];
        $issuer = (string) (is_array($iss['O'] ?? null) ? $iss['O'][0] : ($iss['O'] ?? ($iss['CN'] ?? 'an unknown issuer')));
        $self = ($x['subject'] ?? null) === ($x['issuer'] ?? 1);
        return ['names' => $names, 'issuer' => $self ? 'itself (self-signed)' : $issuer, 'valid_to' => isset($x['validTo_time_t']) ? (int) $x['validTo_time_t'] : null];
    }

    /** @param resource $sock */
    private static function line($sock): string
    {
        $l = fgets($sock, 600);
        return $l === false ? '' : trim($l);
    }

    /** SMTP multi-line reply: "250-..." continues, "250 ..." ends. @param resource $sock */
    private static function untilFinal($sock): void
    {
        for ($i = 0; $i < 30; $i++) {
            $l = self::line($sock);
            if ($l === '' || !isset($l[3]) || $l[3] !== '-') {
                return;
            }
        }
    }

    /** @param resource $sock */
    private static function untilTagged($sock, string $tag): void
    {
        for ($i = 0; $i < 30; $i++) {
            $l = self::line($sock);
            if ($l === '' || str_starts_with($l, $tag . ' ')) {
                return;
            }
        }
    }
}
