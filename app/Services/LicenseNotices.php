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

    /** @return array{subject:string,text:string,html:string} */
    public static function reminder(string $kind, string $name, string $expiresAt, string $renewUrl, string $app, bool $selfHosted): array
    {
        $date = gmdate('j M Y', (int) strtotime($expiresAt . ' UTC'));
        $subject = match ($kind) {
            'expired' => "Your $app license has expired",
            'd3' => "Your $app license expires in a few days",
            default => "Your $app license expires on $date",
        };
        $lead = $kind === 'expired'
            ? "Your $app license expired on $date, so sending is paused."
            : "Your $app license expires on $date.";
        $how = $selfHosted
            ? "Open the link, paste your license token (you can copy it from the License page of your install) and pay. Your install picks up the new date by itself."
            : "Sign in, open License → Renew and pay. Your account keeps working without any other change.";
        $text = "Hi $name,\n\n$lead\n$how\n\nRenew here: $renewUrl\n\nRenewing early loses nothing: the new period is added after your current end date.\n";
        $html = '<p>Hi ' . htmlspecialchars($name, ENT_QUOTES) . ',</p><p>' . htmlspecialchars($lead, ENT_QUOTES) . '</p><p>' . htmlspecialchars($how, ENT_QUOTES)
            . '</p><p><a href="' . htmlspecialchars($renewUrl, ENT_QUOTES) . '">Renew your license</a></p><p>Renewing early loses nothing: the new period is added after your current end date.</p>';
        return ['subject' => $subject, 'text' => $text, 'html' => $html];
    }

    /** @return array{subject:string,text:string,html:string} */
    public static function receipt(string $name, string $planName, string $amount, string $reference, string $receiptUrl, string $kind, string $app): array
    {
        $renewal = $kind !== 'new';
        $what = match ($kind) {
            'renewal' => "your $app license renewal ($planName)",
            'upgrade' => "your $app plan upgrade ($planName)",
            default   => "your $app license ($planName)",
        };
        $text = "Hi $name,\n\nThank you. We received $amount for $what.\nReference: $reference\n\nYour receipt" . ($renewal ? '' : ' and license token') . ": $receiptUrl\nKeep this link private.\n";
        $h = fn (string $v) => htmlspecialchars($v, ENT_QUOTES);
        $html = '<p>Hi ' . $h($name) . ',</p><p>Thank you. We received <strong>' . $h($amount) . '</strong> for ' . $h($what) . '.<br>Reference: ' . $h($reference)
            . '</p><p><a href="' . $h($receiptUrl) . '">Open your receipt' . ($renewal ? '' : ' and license token') . '</a><br>Keep this link private.</p>';
        return ['subject' => "Receipt for $what", 'text' => $text, 'html' => $html];
    }
}
