<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Plain-language help for a failed mail-server test: provider-specific steps (Gmail needs an app password) and a
 * description of which server really answered. Pure text logic: the network look-up is done by ServerProbe.
 */
final class ConnectionAdvice
{
    /** @return ?string 'google' | 'microsoft' | 'yahoo' | null */
    public static function provider(string $host): ?string
    {
        $h = strtolower(trim($host));
        return match (true) {
            (bool) preg_match('/(^|\.)(gmail\.com|googlemail\.com)$/', $h) => 'google',
            (bool) preg_match('/(^|\.)(office365\.com|outlook\.com|hotmail\.com|live\.com|outlook\.office365\.com)$/', $h) => 'microsoft',
            (bool) preg_match('/(^|\.)(yahoo\.com|ymail\.com|aol\.com|yahoodns\.net)$/', $h) => 'yahoo',
            default => null,
        };
    }

    public static function looksLikeLoginFailure(string $error): bool
    {
        return (bool) preg_match('/login failed|authentication|auth(enticat)?ion failed|username and password|invalid credentials|535|534|AUTHENTICATIONFAILED|app(lication)?[- ]specific password|basic authentication/i', $error);
    }

    /** Names a certificate is valid for, compared with the host asked for. Wildcards cover one label. @param string[] $names */
    public static function certMatches(string $host, array $names): bool
    {
        $host = strtolower(rtrim($host, '.'));
        foreach ($names as $n) {
            $n = strtolower(rtrim(trim($n), '.'));
            if ($n === '') {
                continue;
            }
            if ($n === $host) {
                return true;
            }
            if (str_starts_with($n, '*.') && substr_count($host, '.') === substr_count($n, '.')
                && str_ends_with($host, substr($n, 1)) && strlen($host) > strlen($n) - 1) {
                return true;
            }
        }
        return false;
    }

    /** Steps for the error text itself, whichever server answered. @return string[] lines */
    public static function forError(string $error, string $host, string $kind): array
    {
        $isGoogle = self::provider($host) === 'google';
        $appPassword = (bool) preg_match('/application-specific password|app(lication)?[- ]specific|185833|534-5\.7\.9|webloginrequired|please log in via your web browser/i', $error);
        $lines = [];
        if ($appPassword || ($isGoogle && self::looksLikeLoginFailure($error))) {
            $lines[] = 'Gmail does not accept your normal Google password here. It needs an app password:';
            $lines[] = '1. Turn on 2-Step Verification for the Google account (Google Account → Security).';
            $lines[] = '2. Open https://myaccount.google.com/apppasswords and create an app password called "TEmailBox". Google shows 16 letters.';
            $lines[] = '3. Paste those 16 letters, without spaces, as the password here. The user name is your full Gmail address.';
            $lines[] = $kind === 'imap'
                ? 'Receiving mail: imap.gmail.com, port 993, SSL/TLS.'
                : 'Sending mail: smtp.gmail.com, port 587 with TLS (STARTTLS), or port 465 with SSL/TLS.';
            $lines[] = 'No app-passwords page? 2-Step Verification is off, or a Google Workspace admin has blocked app passwords.';
            return $lines;
        }
        $p = self::provider($host);
        if ($p === 'yahoo' && self::looksLikeLoginFailure($error)) {
            return ['Yahoo and AOL need an app password, not your normal password: Account Security → Generate app password. Use your full email address as the user name.'];
        }
        if ($p === 'microsoft' && (self::looksLikeLoginFailure($error) || stripos($error, 'SmtpClientAuthentication') !== false)) {
            return ['Microsoft often turns off password sign-in for mail apps. If your password is right, ask your Microsoft 365 admin to allow "Authenticated SMTP" for this mailbox, or use another sending service.'];
        }
        if (self::looksLikeLoginFailure($error)) {
            return ['The server refused the user name or password. Check the user name (many providers want the full email address), retype the password, and check whether your provider requires an app password.'];
        }
        return [];
    }

    /**
     * What the probe found, as advice. $probe comes from ServerProbe::inspect().
     * @param array<string,mixed>|null $probe @return string[] lines
     */
    public static function forProbe(string $host, int $port, ?array $probe): array
    {
        if (!$probe || empty($probe['reached'])) {
            return [];
        }
        $lines = [];
        $cert = $probe['cert'] ?? null;
        $banner = trim((string) ($probe['banner'] ?? ''));
        $who = 'The server at ' . ($probe['ip'] ?? 'that address');
        $isGoogle = self::provider($host) === 'google';
        $bannerGoogle = (bool) preg_match('/\bgsmtp\b|google|gmail|\bimap ready for requests\b/i', $banner);
        $bannerOther = (bool) preg_match('/exim|postfix|sendmail|dovecot|cpanel|plesk|courier|qmail|zimbra|hmail/i', $banner);

        if ($cert) {
            $names = (array) ($cert['names'] ?? []);
            $matches = self::certMatches($host, $names);
            $issuer = (string) ($cert['issuer'] ?? 'an unknown issuer');
            $shown = $names ? implode(', ', array_slice($names, 0, 3)) : 'an unknown name';
            if ($matches) {
                $lines[] = "$who identified itself as $host (certificate issued by $issuer).";
                if ($isGoogle) {
                    $lines[] = stripos($issuer, 'Google') !== false
                        ? 'That is really Google, so the connection is fine and the problem is the login. Use an app password (steps above).'
                        : 'The certificate says Gmail but was not issued by Google, which is unusual. If this keeps happening, ask your hosting provider whether outgoing mail is being intercepted.';
                }
            } else {
                $lines[] = "You asked for $host, but the server that answered shows a certificate for $shown, issued by $issuer.";
                if ($isGoogle) {
                    $lines[] = 'That is not Google. Your hosting provider is most likely blocking or redirecting outgoing mail to Gmail (many shared hosts do this to stop spam), so your login went to the wrong server and was rejected there.';
                    $lines[] = 'What to do: try port 587 with STARTTLS instead of 465; ask your host to allow outgoing SMTP to smtp.gmail.com on ports 465 and 587; or use the mail server your host provides, or a sending service such as Brevo, Mailgun or Amazon SES.';
                    $lines[] = 'Do not tick "Trust this server\'s certificate" for Gmail: it would send your Gmail app password to a server that is not Google.';
                } else {
                    $lines[] = "If $shown is your provider's real server name, use it as the host. Otherwise ask your provider which host name to use.";
                }
            }
        }
        if ($banner !== '') {
            $lines[] = 'Its greeting was: "' . mb_substr($banner, 0, 120) . '".';
            if ($isGoogle && !$bannerGoogle && $bannerOther) {
                $lines[] = 'Gmail does not greet like that. This is a different mail server.';
            }
        }
        return $lines;
    }

    /**
     * Everything to show after a failed test: the problem, then help. Empty advice leaves just the problem.
     * @param array<string,mixed>|null $probe
     */
    public static function forFailure(string $error, string $host, int $port, string $kind, ?array $probe): string
    {
        $parts = [];
        $probeLines = self::forProbe($host, $port, $probe);
        $errLines = self::forError($error, $host, $kind);
        // When the answering server is not the provider asked for, the provider's own steps would send the person the wrong way.
        $notThem = self::provider($host) === 'google' && $probe && !empty($probe['reached']) && !empty($probe['cert'])
            && !self::certMatches($host, (array) ($probe['cert']['names'] ?? []));
        if ($probeLines && $notThem) {
            $parts = $probeLines;
        } else {
            $parts = array_merge($errLines, $errLines && $probeLines ? [''] : [], $probeLines);
        }
        return implode("\n", $parts);
    }
}
