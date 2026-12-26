<?php
declare(strict_types=1);

namespace App\Services;

/** HOSTED EDITION ONLY. Pure coupon rules (no database): what a code is worth and whether it may be used. */
final class CouponRules
{
    /** Paystack will not charge less than this, so a coupon may not push the price below it (1.00 in the currency). */
    public const MIN_CHARGE_MINOR = 100;

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim($code)) ?? '');
    }

    /**
     * Validate admin input for a new coupon.
     * @return array{0:?array<string,mixed>,1:?string}
     */
    public static function parse(string $code, string $kind, string $value, ?int $planId, string $maxUses, string $expires, string $note): array
    {
        $code = self::normalize($code);
        if (strlen($code) < 3 || strlen($code) > 40) {
            return [null, 'The code must be 3 to 40 letters, numbers, dashes or underscores.'];
        }
        if (!in_array($kind, ['percent', 'fixed'], true)) {
            return [null, 'Choose percent or fixed amount.'];
        }
        if (!is_numeric($value) || (float) $value <= 0) {
            return [null, 'Enter how much the coupon takes off.'];
        }
        $v = round((float) $value, 2);
        if ($kind === 'percent' && ($v < 1 || $v > 99)) {
            return [null, 'A percent coupon must be between 1 and 99. (100% would make the order free; contact the customer and issue a token instead.)'];
        }
        $max = null;
        if (trim($maxUses) !== '') {
            if (!ctype_digit(trim($maxUses)) || (int) $maxUses < 1) {
                return [null, 'Maximum uses must be a whole number of 1 or more, or blank for unlimited.'];
            }
            $max = (int) $maxUses;
        }
        $exp = null;
        if (trim($expires) !== '') {
            $t = strtotime(trim($expires) . ' 23:59:59 UTC');
            if ($t === false) {
                return [null, 'The expiry date is not valid.'];
            }
            $exp = gmdate('Y-m-d H:i:s', $t);
        }
        return [['code' => $code, 'kind' => $kind, 'value' => $v, 'plan_id' => $planId ?: null, 'max_uses' => $max, 'expires_at' => $exp, 'note' => trim($note) !== '' ? mb_substr(trim($note), 0, 190) : null], null];
    }

    /**
     * May this coupon be used for this plan right now?
     * @param ?array<string,mixed> $coupon  the coupons row, or null when the code does not exist
     * @param int $paidUses                 payments already paid with it
     * @return ?string an error to show the buyer, or null when fine
     */
    public static function check(?array $coupon, int $planId, int $now, int $paidUses): ?string
    {
        if ($coupon === null || (int) $coupon['is_active'] !== 1) {
            return 'That coupon code is not valid.';
        }
        if ($coupon['expires_at'] !== null && strtotime($coupon['expires_at'] . ' UTC') < $now) {
            return 'That coupon has expired.';
        }
        if ($coupon['plan_id'] !== null && (int) $coupon['plan_id'] !== $planId) {
            return 'That coupon is not valid for this plan.';
        }
        if ($coupon['max_uses'] !== null && $paidUses >= (int) $coupon['max_uses']) {
            return 'That coupon has already been used the maximum number of times.';
        }
        return null;
    }

    /**
     * @param int $priceMinor price in kobo/cents
     * @return array{0:int,1:int,2:?string} [amount to charge, discount, error]
     */
    public static function apply(int $priceMinor, array $coupon): array
    {
        $off = $coupon['kind'] === 'percent'
            ? (int) round($priceMinor * ((float) $coupon['value'] / 100))
            : (int) round(((float) $coupon['value']) * 100);
        $off = min($off, $priceMinor);
        $final = $priceMinor - $off;
        if ($final < self::MIN_CHARGE_MINOR) {
            return [$priceMinor, 0, 'This coupon would make the order free, which cannot be paid online. Please contact us.'];
        }
        return [$final, $off, null];
    }

    public static function describe(array $coupon, string $currency): string
    {
        return $coupon['kind'] === 'percent'
            ? t(':n% off', ['n' => rtrim(rtrim(number_format((float) $coupon['value'], 2), '0'), '.')])
            : t(':amount off', ['amount' => PaymentRules::money((int) round(((float) $coupon['value']) * 100), $currency)]);
    }
}
