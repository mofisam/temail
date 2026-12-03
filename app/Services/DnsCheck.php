<?php
declare(strict_types=1);

namespace App\Services;

/** Looks at a domain's SPF, DKIM and DMARC records and explains them. The analysis functions are pure; only lookup() touches the network. */
final class DnsCheck
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';

    public static function domainOf(string $email): string
    {
        $at = strrpos($email, '@');
        return $at === false ? '' : strtolower(substr($email, $at + 1));
    }

    public static function validDomain(string $d): bool
    {
        return strlen($d) <= 253 && (bool) preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', $d);
    }

    public static function validSelector(string $s): bool
    {
        return (bool) preg_match('/^[a-z0-9]([a-z0-9._-]{0,60}[a-z0-9])?$/i', $s);
    }

    /** @return array{ok:bool,txt:string[]} ok=false means the lookup itself failed (not the same as "no record") */
    public static function lookup(string $name): array
    {
        if (!self::validDomain($name) && !preg_match('/^[a-z0-9._-]+\.[a-z0-9.-]+$/i', $name)) {
            return ['ok' => false, 'txt' => []];
        }
        $recs = @dns_get_record($name, DNS_TXT);
        if ($recs === false) {
            return ['ok' => false, 'txt' => []];
        }
        $out = [];
        foreach ($recs as $r) {
            $out[] = isset($r['entries']) && is_array($r['entries']) ? implode('', $r['entries']) : (string) ($r['txt'] ?? '');
        }
        return ['ok' => true, 'txt' => $out];
    }

    /**
     * @param string[] $txt TXT records at the domain itself
     * @return array{status:string,record:?string,notes:string[]}
     */
    public static function spf(array $txt): array
    {
        $spf = array_values(array_filter($txt, static fn($t) => (bool) preg_match('/^\s*v=spf1(\s|$)/i', $t)));
        if (!$spf) {
            return ['status' => self::FAIL, 'record' => null, 'notes' => ['No SPF record. Receivers cannot tell that your mail provider is allowed to send for this domain, so mail is more likely to go to spam.']];
        }
        if (count($spf) > 1) {
            return ['status' => self::FAIL, 'record' => $spf[0], 'notes' => ['There are ' . count($spf) . ' SPF records. A domain may have exactly one; merge them into a single record or SPF fails completely.']];
        }
        $rec = trim($spf[0]);
        $notes = [];
        $status = self::OK;
        if (preg_match('/(^|\s)\+all(\s|$)/i', $rec)) {
            $status = self::FAIL;
            $notes[] = 'It ends in "+all", which allows anyone on the internet to send as you. Change it to "~all" or "-all".';
        } elseif (preg_match('/(^|\s)\?all(\s|$)/i', $rec)) {
            $status = self::WARN;
            $notes[] = 'It ends in "?all" (neutral), which gives no protection. Use "~all" or "-all".';
        } elseif (!preg_match('/(^|\s)[~-]all(\s|$)/i', $rec) && !preg_match('/redirect=/i', $rec)) {
            $status = self::WARN;
            $notes[] = 'It does not end with "~all" or "-all".';
        }
        $lookups = preg_match_all('/(^|\s)[+~?-]?(include:|a(:|\/|\s|$)|mx(:|\/|\s|$)|ptr|exists:|redirect=)/i', $rec);
        if ($lookups > 10) {
            $status = self::FAIL;
            $notes[] = "It needs about {$lookups} DNS lookups; SPF allows 10, so receivers treat it as broken. Remove unused includes.";
        } elseif ($lookups > 8) {
            $status = $status === self::OK ? self::WARN : $status;
            $notes[] = "It uses about {$lookups} of the 10 DNS lookups SPF allows. Adding another service may break it.";
        }
        if (!$notes) {
            $notes[] = 'Looks good. Make sure it includes your mail provider (the "include:" part they gave you).';
        }
        return ['status' => $status, 'record' => $rec, 'notes' => $notes];
    }

    /** @param string[] $txt TXT records at _dmarc.domain @return array{status:string,record:?string,notes:string[],policy:?string} */
    public static function dmarc(array $txt): array
    {
        $d = array_values(array_filter($txt, static fn($t) => (bool) preg_match('/^\s*v=DMARC1\s*(;|$)/i', $t)));
        if (!$d) {
            return ['status' => self::WARN, 'record' => null, 'policy' => null, 'notes' => ['No DMARC record. Gmail and Yahoo expect one from anyone sending in bulk. Start with "v=DMARC1; p=none; rua=mailto:you@yourdomain" to receive reports without affecting delivery.']];
        }
        if (count($d) > 1) {
            return ['status' => self::FAIL, 'record' => $d[0], 'policy' => null, 'notes' => ['More than one DMARC record. Keep only one.']];
        }
        $rec = trim($d[0]);
        $policy = preg_match('/(^|;)\s*p\s*=\s*(none|quarantine|reject)\s*(;|$)/i', $rec, $m) ? strtolower($m[2]) : null;
        if ($policy === null) {
            return ['status' => self::FAIL, 'record' => $rec, 'policy' => null, 'notes' => ['The record has no valid p= policy (none, quarantine or reject).']];
        }
        if ($policy === 'none') {
            return ['status' => self::OK, 'record' => $rec, 'policy' => $policy, 'notes' => ['Policy "none" is a fine start: it only collects reports. Once SPF and DKIM pass for everything you send, move to "quarantine".']];
        }
        return ['status' => self::OK, 'record' => $rec, 'policy' => $policy, 'notes' => ["Policy \"{$policy}\" is active. Good."]];
    }

    /** @param string[] $txt TXT records at selector._domainkey.domain @return array{status:string,record:?string,notes:string[]} */
    public static function dkim(array $txt): array
    {
        $k = array_values(array_filter($txt, static fn($t) => (bool) preg_match('/(^|;)\s*p\s*=/i', $t) || (bool) preg_match('/v=DKIM1/i', $t)));
        if (!$k) {
            return ['status' => self::FAIL, 'record' => null, 'notes' => ['No DKIM key found at this selector. Check the selector name your mail provider gave you, or publish the DKIM record they show in their dashboard.']];
        }
        $rec = trim($k[0]);
        if (preg_match('/(^|;)\s*p\s*=\s*(;|$)/i', $rec)) {
            return ['status' => self::FAIL, 'record' => $rec, 'notes' => ['The key is empty (p=), which means it was revoked. Publish a current key.']];
        }
        return ['status' => self::OK, 'record' => mb_substr($rec, 0, 160) . (mb_strlen($rec) > 160 ? '…' : ''), 'notes' => ['A DKIM public key is published. Your mail provider signs outgoing mail with the matching private key.']];
    }

    /** DKIM check is skipped when no selector is given. @return array{status:string,record:?string,notes:string[]}|null */
    public static function checkAll(string $domain, string $selector, ?callable $lookup = null): array
    {
        $lookup ??= [self::class, 'lookup'];
        $out = ['domain' => $domain, 'lookupFailed' => false];
        $s = $lookup($domain);
        $dm = $lookup('_dmarc.' . $domain);
        if (!$s['ok'] && !$dm['ok']) {
            $out['lookupFailed'] = true;
        }
        $out['spf'] = self::spf($s['txt']);
        $out['dmarc'] = self::dmarc($dm['txt']);
        $out['dkim'] = null;
        if ($selector !== '') {
            $out['dkim'] = self::dkim($lookup($selector . '._domainkey.' . $domain)['txt']);
        }
        return $out;
    }
}
