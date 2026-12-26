<?php
declare(strict_types=1);

namespace App\Services;

/** Pure rules and wording for the emails the vendor sends about licenses. No database, no network. */
final class LicenseNotices
{
    /** Which reminder is due for a license that expires at $expiresAt (UTC 'Y-m-d H:i:s'); null when none. */
    public static function due(?string $expiresAt, int $now): ?string
    {
        if ($expiresAt === null) {
            return null;
        }
        $exp = strtotime($expiresAt . ' UTC');
        if ($exp === false) {
            return null;
        }
        $left = $exp - $now;
        if ($left <= 0) {
            return $left > -7 * 86400 ? 'expired' : null; // stop nagging a week after it ended
        }
        if ($left <= 3 * 86400) {
            return 'd3';
        }
        if ($left <= 14 * 86400) {
            return 'd14';
        }
        return null;
    }

    /** Pull "email" out of "Name <email>" or a bare address. */
    public static function emailFrom(?string $issuedTo): ?string
    {
        $s = (string) $issuedTo;
        if (preg_match('/<([^<>@\s]+@[^<>\s]+)>/', $s, $m)) {
            return $m[1];
        }
        $s = trim($s);
        return filter_var($s, FILTER_VALIDATE_EMAIL) ? $s : null;
    }

    /** @return array{subject:string,text:string,html:string} written in $lang (English when none) */
    public static function reminder(string $kind, string $name, string $expiresAt, string $renewUrl, string $app, bool $selfHosted, ?string $lang = null): array
    {
        $date = loc_date(new \DateTimeImmutable($expiresAt, new \DateTimeZone('UTC')), 'j M Y', $lang);
        $t = static fn(string $k, array $v = []): string => Lang::tr($k, $v + ['app' => $app, 'date' => $date, 'name' => $name, 'url' => $renewUrl], $lang);
        $subject = match ($kind) {
            'expired' => $t('Your :app license has expired'),
            'd3' => $t('Your :app license expires in a few days'),
            default => $t('Your :app license expires on :date'),
        };
        $lead = $kind === 'expired'
            ? $t('Your :app license expired on :date, so sending is paused.')
            : $t('Your :app license expires on :date.');
        $how = $selfHosted
            ? $t('Open the link, paste your license token (you can copy it from the License page of your install) and pay. Your install picks up the new date by itself.')
            : $t('Sign in, open License → Renew and pay. Your account keeps working without any other change.');
        $early = $t('Renewing early loses nothing: the new period is added after your current end date.');
        $text = $t('Hi :name,') . "\n\n$lead\n$how\n\n" . $t('Renew here: :url') . "\n\n$early\n";
        $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $html = '<p>' . $h($t('Hi :name,')) . '</p><p>' . $h($lead) . '</p><p>' . $h($how)
            . '</p><p><a href="' . $h($renewUrl) . '">' . $h($t('Renew your license')) . '</a></p><p>' . $h($early) . '</p>';
        return ['subject' => $subject, 'text' => $text, 'html' => $html];
    }

    /** @return array{subject:string,text:string,html:string} written in $lang (English when none) */
    public static function receipt(string $name, string $planName, string $amount, string $reference, string $receiptUrl, string $kind, string $app, ?string $lang = null): array
    {
        $renewal = $kind !== 'new';
        $t = static fn(string $k, array $v = []): string => Lang::tr($k, $v + ['app' => $app, 'plan' => $planName, 'name' => $name, 'amount' => $amount, 'ref' => $reference, 'url' => $receiptUrl], $lang);
        $what = match ($kind) {
            'renewal' => $t('your :app license renewal (:plan)'),
            'upgrade' => $t('your :app plan upgrade (:plan)'),
            default   => $t('your :app license (:plan)'),
        };
        $thanks = $t('Thank you. We received :amount for :what.', ['what' => $what]);
        $open = $renewal ? $t('Your receipt: :url') : $t('Your receipt and license token: :url');
        $text = $t('Hi :name,') . "\n\n$thanks\n" . $t('Reference: :ref') . "\n\n$open\n" . $t('Keep this link private.') . "\n";
        $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $html = '<p>' . $h($t('Hi :name,')) . '</p><p>' . $h($thanks) . '<br>' . $h($t('Reference: :ref'))
            . '</p><p><a href="' . $h($receiptUrl) . '">' . $h($renewal ? $t('Open your receipt') : $t('Open your receipt and license token')) . '</a><br>' . $h($t('Keep this link private.')) . '</p>';
        return ['subject' => $t('Receipt for :what', ['what' => $what]), 'text' => $text, 'html' => $html];
    }
}
