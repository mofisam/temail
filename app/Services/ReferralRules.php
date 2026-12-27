<?php
declare(strict_types=1);

namespace App\Services;

/** HOSTED EDITION ONLY. Pure rules for referral (affiliate) codes: a coupon that also names who brought the buyer. */
final class ReferralRules
{
    public const MAX_COMMISSION = 50;

    /**
     * Validate the optional referrer fields of a coupon. All blank = an ordinary coupon.
     * @return array{0:?array<string,mixed>,1:?string}  [fields for the coupons row, error]
     */
    public static function parse(string $name, string $email, string $percent): array
    {
        $name = trim($name);
        $email = trim($email);
        $percent = trim($percent);
        $none = ['referrer_name' => null, 'referrer_email' => null, 'commission_percent' => null];
        if ($name === '' && $email === '' && $percent === '') {
            return [$none, null];
        }
        if ($name === '') {
            return [null, 'Give the referrer a name.'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [null, 'The referrer email does not look right.'];
        }
        $pc = null;
        if ($percent !== '') {
            if (!is_numeric($percent) || (float) $percent < 0 || (float) $percent > self::MAX_COMMISSION) {
                return [null, 'The commission must be between 0 and 50 percent.'];
            }
            $pc = round((float) $percent, 2);
        }
        return [['referrer_name' => mb_substr($name, 0, 120), 'referrer_email' => $email !== '' ? mb_substr($email, 0, 190) : null, 'commission_percent' => $pc], null];
    }

    /** Commission owed on money actually received (kobo/cents), rounded down so we never overpay. */
    public static function commissionMinor(int $revenueMinor, ?float $percent): int
    {
        if ($percent === null || $percent <= 0 || $revenueMinor <= 0) {
            return 0;
        }
        return (int) floor($revenueMinor * $percent / 100);
    }

    /** A code from a ?ref= link: only the characters a coupon code may have, or '' when there is nothing usable. */
    public static function fromLink(string $raw): string
    {
        $code = CouponRules::normalize(substr($raw, 0, 60));
        return strlen($code) >= 3 && strlen($code) <= 40 ? $code : '';
    }
}
