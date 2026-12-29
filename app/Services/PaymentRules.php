<?php
declare(strict_types=1);

namespace App\Services;

/** HOSTED EDITION ONLY. Pure rules for Paystack payments (no database, no network), so they can be tested. */
final class PaymentRules
{
    public const CURRENCIES = ['NGN', 'GHS', 'ZAR', 'KES', 'USD'];

    /** 49999.5 -> 4999950. Paystack takes the smallest unit (kobo, pesewas, cents). */
    public static function toMinor(float|string $price): int
    {
        return (int) round(((float) $price) * 100);
    }

    public static function money(int $minor, string $currency): string
    {
        $sym = ['NGN' => '₦', 'GHS' => 'GH₵', 'ZAR' => 'R', 'KES' => 'KSh ', 'USD' => '$'][$currency] ?? ($currency . ' ');
        return $sym . number_format($minor / 100, $minor % 100 === 0 ? 0 : 2);
    }

    public static function newReference(): string
    {
        return 'TM-' . gmdate('ymd') . '-' . strtoupper(bin2hex(random_bytes(6)));
    }

    /** Validate the checkout form. @return array{0:?array{name:string,email:string,edition:string},1:?string} */
    /** May this plan be sold for the chosen edition? Only plans marked "can be self-hosted" are sold for a customer's own domain. */
    public static function editionError(array $plan, string $edition): ?string
    {
        if ($edition === 'selfhosted' && (int) ($plan['allow_selfhost'] ?? 0) !== 1) {
            return t("The :plan plan runs on TEmailBox's servers only. Choose a plan that can be installed on your own domain, or pick the hosted option.", ['plan' => $plan['name'] ?? t('chosen')]);
        }
        return null;
    }

    public static function parseCheckout(string $name, string $email, string $edition): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $email = strtolower(trim($email));
        if ($name === '' || mb_strlen($name) > 120) {
            return [null, 'Enter your name.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            return [null, 'Enter a valid email address. Your receipt is tied to it.'];
        }
        return [['name' => $name, 'email' => $email, 'edition' => $edition === 'selfhosted' ? 'selfhosted' : 'hosted'], null];
    }

    /**
     * Is this Paystack "verify" answer proof that THIS payment was made in full?
     * Never trust the browser or the webhook body alone: the verify answer from Paystack's API decides, and the amount
     * and currency must equal what we stored when checkout started.
     *
     * @param array<string,mixed> $payment our payments row
     * @param array<string,mixed> $data    Paystack's "data" object from /transaction/verify
     * @return array{0:bool,1:string} [ok, reason]
     */
    public static function judge(array $payment, array $data): array
    {
        if (($data['status'] ?? '') !== 'success') {
            return [false, 'Paystack reports status "' . (string) ($data['status'] ?? 'unknown') . '".'];
        }
        if (!hash_equals((string) $payment['reference'], (string) ($data['reference'] ?? ''))) {
            return [false, 'Reference mismatch.'];
        }
        if ((int) ($data['amount'] ?? -1) !== (int) $payment['amount_minor']) {
            return [false, 'Amount paid (' . (int) ($data['amount'] ?? 0) . ') does not match the price (' . (int) $payment['amount_minor'] . ').'];
        }
        if (strtoupper((string) ($data['currency'] ?? '')) !== strtoupper((string) $payment['currency'])) {
            return [false, 'Currency mismatch.'];
        }
        return [true, ''];
    }

    /** Paystack signs the raw webhook body with your secret key: HMAC-SHA512, hex, in x-paystack-signature. */
    public static function webhookSignatureOk(string $rawBody, string $signatureHeader, string $secretKey): bool
    {
        if ($secretKey === '' || $signatureHeader === '') {
            return false;
        }
        return hash_equals(hash_hmac('sha512', $rawBody, $secretKey), strtolower(trim($signatureHeader)));
    }

    /**
     * Can this license be renewed by paying? @param ?array<string,mixed> $token license_tokens row
     * @return array{0:bool,1:string} [yes/no, why not]
     */
    public static function renewable(?array $token): array
    {
        if (!$token) {
            return [false, 'No license was found to renew.'];
        }
        return match ((string) $token['status']) {
            'unused'    => [false, 'This token has not been activated yet, so there is nothing to renew.'],
            'suspended' => [false, 'This license is suspended. Contact support before renewing.'],
            'revoked'   => [false, 'This license was cancelled and cannot be renewed. Contact support.'],
            default     => $token['expires_at'] === null
                ? [false, 'This is a lifetime license. It never expires.']
                : [true, ''],
        };
    }

    /** New expiry: the plan period is added to whichever is later, the current expiry or now (so renewing early loses no days). */
    public static function renewedExpiry(?string $currentExpiry, int $durationDays, int $now): string
    {
        $from = $currentExpiry !== null ? max($now, (int) strtotime($currentExpiry . ' UTC')) : $now;
        return gmdate('Y-m-d H:i:s', $from + max(1, $durationDays) * 86400);
    }

    /** Expiry after taking a renewal's days back. Never moves a license that has no expiry. */
    public static function refundedExpiry(?string $currentExpiry, int $durationDays): ?string
    {
        if ($currentExpiry === null) {
            return null;
        }
        return gmdate('Y-m-d H:i:s', (int) strtotime($currentExpiry . ' UTC') - max(1, $durationDays) * 86400);
    }

    /** Only a finished, paid payment can be refunded, and only once. */
    public static function refundable(array $p): bool
    {
        return $p['status'] === 'paid' && $p['refunded_at'] === null && PaymentService::done($p);
    }

    /**
     * Price to move a running license to a bigger plan for the days it has left (pay the difference in daily price).
     * @param ?array $token license_tokens row  @param ?array $old current plan  @param array $new wanted plan
     * @return array{0:?int,1:?string,2:int} [amount in kobo/cents, error, days left]
     */
    public static function upgradeQuote(?array $token, ?array $old, array $new, int $now): array
    {
        if (!$token || $token['status'] !== 'active' || $token['expires_at'] === null) {
            return [null, 'Only a running, time-limited license can be upgraded. Renew first if it has ended.', 0];
        }
        $exp = (int) strtotime($token['expires_at'] . ' UTC');
        if ($exp <= $now) {
            return [null, 'Your license has ended. Renew it first, choosing the bigger plan.', 0];
        }
        $days = (int) ceil(($exp - $now) / 86400);
        if (!$old || $old['duration_days'] === null || (float) $old['price'] <= 0 || $new['duration_days'] === null || (int) $new['duration_days'] < 1) {
            return [null, 'This plan change cannot be priced automatically. Contact us.', $days];
        }
        if ((int) $old['id'] === (int) $new['id'] || (float) $new['price'] <= (float) $old['price']) {
            return [null, 'Choose a bigger plan than your current one.', $days];
        }
        $perDay = (float) $new['price'] / (int) $new['duration_days'] - (float) $old['price'] / (int) $old['duration_days'];
        $minor = (int) round($perDay * $days * 100);
        if ($perDay <= 0 || $minor < CouponRules::MIN_CHARGE_MINOR) {
            return [null, 'With only ' . $days . ' day' . ($days === 1 ? '' : 's') . ' left the difference is too small to charge. Renew into the bigger plan instead.', $days];
        }
        return [$minor, null, $days];
    }
}
