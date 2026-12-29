<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Plan;

/** HOSTED EDITION ONLY. Checkout and fulfilment. The license token is created only after Paystack's own API confirms the payment. */
final class PaymentService
{
    private const MAX_PENDING_PER_IP_HOUR = 12;

    /** @return array{0:?string,1:?string} [Paystack checkout URL, error] */
    public static function start(array $plan, string $name, string $email, string $edition, string $ip, ?int $renewsTokenId = null, string $couponCode = '', ?int $termDays = null): array
    {
        if (!PaystackClient::configured()) {
            return [null, 'Online payment is not switched on yet. Please contact us to buy.'];
        }
        $opt = PlanTerms::resolve($plan, \App\Models\PlanTerm::forPlan((int) $plan['id']), $termDays);
        if ($opt === null) {
            return [null, 'That length is not sold for this plan. Choose one from the list.'];
        }
        if ((float) $opt['price'] <= 0 || (int) $plan['is_active'] !== 1) {
            return [null, 'That plan cannot be bought online.'];
        }
        if ($renewsTokenId === null && ($e = PaymentRules::editionError($plan, $edition)) !== null) {
            return [null, $e];
        }
        $db = Database::conn();
        $recent = (int) $db->value("SELECT COUNT(*) FROM payments WHERE ip_address = ? AND created_at > ?", [$ip, gmdate('Y-m-d H:i:s', time() - 3600)]);
        if ($recent >= self::MAX_PENDING_PER_IP_HOUR) {
            return [null, 'Too many checkout attempts. Try again in an hour.'];
        }
        $ref = PaymentRules::newReference();
        $key = bin2hex(random_bytes(16));
        $minor = $opt['minor'];
        $cur = PaystackClient::currency();
        $couponId = null;
        $off = 0;
        if (CouponRules::normalize($couponCode) !== '') {
            $coupon = \App\Models\Coupon::byCode(CouponRules::normalize($couponCode));
            $err = CouponRules::check($coupon, (int) $plan['id'], time(), $coupon ? \App\Models\Coupon::paidUses((int) $coupon['id']) : 0);
            if ($err !== null) {
                return [null, $err];
            }
            [$minor, $off, $err] = CouponRules::apply($minor, $coupon);
            if ($err !== null) {
                return [null, $err];
            }
            $couponId = (int) $coupon['id'];
        }
        $db->run(
            'INSERT INTO payments (reference, access_key, email, buyer_name, plan_id, term_days, edition, amount_minor, discount_minor, currency, ip_address, renews_token_id, coupon_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ref, $key, $email, $name, (int) $plan['id'], $opt['days'], $edition, $minor, $off, $cur, $ip, $renewsTokenId, $couponId]
        );
        [$urlOut, $err] = PaystackClient::initialize($email, $minor, $cur, $ref, site_base() . '/pay/return/' . $key, [
            'plan' => $plan['name'] . ' (' . $opt['label'] . ')', 'edition' => $edition, 'buyer' => $name, 'renewal' => $renewsTokenId !== null,
        ]);
        if ($urlOut === null) {
            $db->run("UPDATE payments SET status = 'failed' WHERE reference = ?", [$ref]);
            return [null, $err];
        }
        return [$urlOut, null];
    }

    /** @return ?array<string,mixed> */
    public static function byKey(string $key): ?array
    {
        return preg_match('/^[a-f0-9]{32}$/', $key) ? Database::conn()->one('SELECT * FROM payments WHERE access_key = ?', [$key]) : null;
    }

    /**
     * Confirm with Paystack and, once only, create the token. Safe to call from the browser return, the webhook, or both at once.
     * @return array{0:string,1:string} [state: paid|pending|failed, message]
     */
    public static function fulfil(string $reference): array
    {
        $res = self::fulfilInner($reference);
        if ($res[0] === 'paid') {
            self::emailReceipt($reference); // best effort; never changes the outcome
        }
        return $res;
    }

    /** Send the receipt email once. Claimed first so a browser return and the webhook cannot both send it. */
    public static function emailReceipt(string $reference): void
    {
        try {
            if (!VendorMail::configured()) {
                return;
            }
            $db = Database::conn();
            $p = $db->one('SELECT * FROM payments WHERE reference = ?', [$reference]);
            if (!$p || !self::done($p) || $p['emailed_at'] !== null) {
                return;
            }
            if ($db->run("UPDATE payments SET emailed_at = ? WHERE id = ? AND emailed_at IS NULL", [gmdate('Y-m-d H:i:s'), $p['id']]) !== 1) {
                return;
            }
            $plan = Plan::find((int) $p['plan_id']);
            $mail = LicenseNotices::receipt(
                (string) $p['buyer_name'], (string) ($plan['name'] ?? 'license') . ($p['term_days'] !== null ? ' (' . PlanTerms::label((int) $p['term_days']) . ')' : ''), PaymentRules::money((int) $p['amount_minor'], (string) $p['currency']),
                $reference, VendorMail::appUrl() . '/pay/return/' . $p['access_key'], $p['renews_token_id'] !== null ? 'renewal' : ($p['upgrade_token_id'] !== null ? 'upgrade' : 'new'), app_name(), Lang::current()
            );
            if (VendorMail::send((string) $p['email'], $mail) !== null) {
                $db->run('UPDATE payments SET emailed_at = NULL WHERE id = ?', [$p['id']]); // try again next time
            }
        } catch (\Throwable $e) {
            error_log('receipt email: ' . $e->getMessage());
        }
    }

    private static function fulfilInner(string $reference): array
    {
        $db = Database::conn();
        $p = $db->one('SELECT * FROM payments WHERE reference = ?', [$reference]);
        if (!$p) {
            return ['failed', 'Unknown payment.'];
        }
        if (self::done($p)) {
            return ['paid', 'Payment received.'];
        }
        [$data, $err] = PaystackClient::verify($reference);
        if ($data === null) {
            return ['pending', (string) $err];
        }
        if (($data['status'] ?? '') !== 'success') {
            $st = (string) ($data['status'] ?? '');
            if (in_array($st, ['failed', 'abandoned', 'reversed'], true)) {
                $db->run("UPDATE payments SET status = 'failed' WHERE reference = ? AND status = 'pending'", [$reference]);
                return ['failed', 'The payment was not completed.'];
            }
            return ['pending', 'Waiting for Paystack to confirm the payment.'];
        }
        [$ok, $why] = PaymentRules::judge($p, $data);
        if (!$ok) {
            error_log('paystack ' . $reference . ': ' . $why);
            $db->run("UPDATE payments SET status = 'failed' WHERE reference = ? AND status = 'pending'", [$reference]);
            return ['failed', 'The payment could not be matched to this order. Contact us with reference ' . $reference . '.'];
        }

        // One fulfilment at a time per payment (browser return and webhook can arrive together).
        $lock = 'temailbox_pay_' . substr(md5($reference), 0, 20);
        if ((int) $db->value('SELECT GET_LOCK(?, 10)', [$lock]) !== 1) {
            return ['pending', 'Still confirming your payment. Refresh in a moment.'];
        }
        try {
            $row = $db->one('SELECT * FROM payments WHERE reference = ?', [$reference]);
            if (self::done($row)) {
                return ['paid', 'Payment received.'];
            }
            $plan = Plan::find((int) $row['plan_id']);
            if ($row['upgrade_token_id'] !== null) {
                return self::applyUpgrade($row, $plan, $data);
            }
            if ($row['renews_token_id'] !== null) {
                return self::applyRenewal($row, $plan, $data);
            }
            $raws = HostedLicense::create([
                'plan_id' => (int) $row['plan_id'], 'grant_type' => 'paid', 'edition' => $row['edition'], 'quantity' => 1,
                'issued_to' => $row['buyer_name'] . ' <' . $row['email'] . '>', 'payment_ref' => $reference,
                'max_activations' => 1, 'notes' => 'Paystack ' . ($plan['name'] ?? '') . ($row['term_days'] !== null ? ' (' . PlanTerms::label((int) $row['term_days']) . ')' : ''), 'created_by' => null, 'term_days' => $row['term_days'],
            ]);
            $raw = $raws[0];
            $tid = (int) $db->value('SELECT id FROM license_tokens WHERE token_hash = ?', [LicenseService::hash($raw)]);
            $db->run(
                "UPDATE payments SET status = 'paid', paid_at = ?, gateway_id = ?, channel = ?, token_id = ?, token_enc = ? WHERE id = ?",
                [gmdate('Y-m-d H:i:s'), substr((string) ($data['id'] ?? ''), 0, 40), substr((string) ($data['channel'] ?? ''), 0, 30), $tid, Crypto::encrypt($raw), $row['id']]
            );
        } catch (\Throwable $e) {
            error_log('paystack fulfil: ' . $e->getMessage());
            return ['pending', 'Payment received, but the license could not be created yet. Refresh in a minute; if it persists, contact us with reference ' . $reference . '.'];
        } finally {
            $db->value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        return ['paid', 'Payment received.'];
    }

    /** A payment is finished once it has produced a token, or has extended one. */
    public static function done(array $p): bool
    {
        return $p['status'] === 'paid' && ($p['token_enc'] || $p['renews_token_id'] !== null || $p['upgrade_token_id'] !== null);
    }

    /** Start paying for a mid-term upgrade. The price is worked out here, never taken from the browser. */
    public static function startUpgrade(array $plan, array $token, string $name, string $email, string $ip): array
    {
        if (!PaystackClient::configured()) {
            return [null, 'Online payment is not switched on yet. Please contact us.'];
        }
        $old = Plan::find((int) $token['plan_id']);
        [$minor, $err] = PaymentRules::upgradeQuote($token, $old, $plan, time());
        if ($minor === null || (int) $plan['is_active'] !== 1) {
            return [null, $err ?? 'That plan is not available.'];
        }
        if (($e = PaymentRules::editionError($plan, (string) $token['edition'])) !== null) {
            return [null, $e];
        }
        $db = Database::conn();
        if ((int) $db->value("SELECT COUNT(*) FROM payments WHERE ip_address = ? AND created_at > ?", [$ip, gmdate('Y-m-d H:i:s', time() - 3600)]) >= self::MAX_PENDING_PER_IP_HOUR) {
            return [null, 'Too many checkout attempts. Try again in an hour.'];
        }
        $ref = PaymentRules::newReference();
        $key = bin2hex(random_bytes(16));
        $cur = PaystackClient::currency();
        $db->run(
            'INSERT INTO payments (reference, access_key, email, buyer_name, plan_id, edition, amount_minor, currency, ip_address, upgrade_token_id, upgrade_from_plan_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ref, $key, $email, $name, (int) $plan['id'], (string) $token['edition'], $minor, $cur, $ip, (int) $token['id'], (int) $token['plan_id']]
        );
        [$to, $e2] = PaystackClient::initialize($email, $minor, $cur, $ref, site_base() . '/pay/return/' . $key, ['plan' => $plan['name'], 'upgrade' => true, 'buyer' => $name]);
        if ($to === null) {
            $db->run("UPDATE payments SET status = 'failed' WHERE reference = ?", [$ref]);
            return [null, $e2];
        }
        return [$to, null];
    }

    /** Paid upgrade: the same license moves to the bigger plan now; its end date does not change. */
    private static function applyUpgrade(array $row, ?array $plan, array $data): array
    {
        $db = Database::conn();
        $t = $db->one('SELECT * FROM license_tokens WHERE id = ?', [(int) $row['upgrade_token_id']]);
        $good = $plan && $t && $t['status'] === 'active' && $t['expires_at'] !== null && strtotime($t['expires_at'] . ' UTC') > time();
        $paid = [gmdate('Y-m-d H:i:s'), substr((string) ($data['id'] ?? ''), 0, 40), substr((string) ($data['channel'] ?? ''), 0, 30)];
        if (!$good) {
            error_log('paystack upgrade ' . $row['reference'] . ': license no longer running');
            $db->run("UPDATE payments SET status = 'paid', paid_at = ?, gateway_id = ?, channel = ? WHERE id = ? AND status <> 'paid'", [...$paid, $row['id']]);
            return ['attention', 'Payment received, but your license could not be upgraded automatically. Contact us with reference ' . $row['reference'] . '.'];
        }
        $db->run('UPDATE license_tokens SET plan_id = ? WHERE id = ?', [(int) $plan['id'], (int) $t['id']]);
        $db->run("UPDATE payments SET status = 'paid', paid_at = ?, gateway_id = ?, channel = ?, token_id = ? WHERE id = ?", [...$paid, (int) $t['id'], $row['id']]);
        return ['paid', 'Payment received.'];
    }

    /**
     * Paid renewal: add the plan period to the existing license. Runs under the payment lock.
     * @return array{0:string,1:string}
     */
    private static function applyRenewal(array $row, ?array $plan, array $data): array
    {
        $db = Database::conn();
        $t = $db->one('SELECT * FROM license_tokens WHERE id = ?', [(int) $row['renews_token_id']]);
        [$ok, $why] = PaymentRules::renewable($t);
        if (!$ok || !$plan || $plan['duration_days'] === null) {
            // money was taken but the license cannot be extended automatically: keep the payment visible for the vendor
            error_log('paystack renewal ' . $row['reference'] . ': ' . $why);
            $db->run("UPDATE payments SET status = 'paid', paid_at = ?, gateway_id = ?, channel = ? WHERE id = ? AND status <> 'paid'", [gmdate('Y-m-d H:i:s'), substr((string) ($data['id'] ?? ''), 0, 40), substr((string) ($data['channel'] ?? ''), 0, 30), $row['id']]);
            return ['attention', 'Payment received, but your license could not be extended automatically (' . $why . ') Contact us with reference ' . $row['reference'] . '.'];
        }
        $new = PaymentRules::renewedExpiry($t['expires_at'], (int) PlanTerms::daysFor($plan, $row['term_days'] !== null ? (int) $row['term_days'] : null), time());
        $db->run("UPDATE license_tokens SET expires_at = ?, plan_id = ?, status = 'active' WHERE id = ?", [$new, (int) $plan['id'], (int) $t['id']]);
        $db->run(
            "UPDATE payments SET status = 'paid', paid_at = ?, gateway_id = ?, channel = ?, token_id = ? WHERE id = ?",
            [gmdate('Y-m-d H:i:s'), substr((string) ($data['id'] ?? ''), 0, 40), substr((string) ($data['channel'] ?? ''), 0, 30), (int) $t['id'], $row['id']]
        );
        return ['paid', 'Payment received.'];
    }

    /**
     * Take back what a payment gave. Idempotent: the status change is the claim, so the admin button and Paystack's
     * refund.processed webhook can both arrive. A new license is revoked; a renewal loses the days it added.
     * @return bool true when this call did the work
     */
    public static function applyRefund(string $reference): bool
    {
        $db = Database::conn();
        $p = $db->one('SELECT * FROM payments WHERE reference = ?', [$reference]);
        if (!$p || !PaymentRules::refundable($p)) {
            return false;
        }
        if ($db->run("UPDATE payments SET status = 'refunded', refunded_at = ? WHERE id = ? AND status = 'paid'", [gmdate('Y-m-d H:i:s'), $p['id']]) !== 1) {
            return false;
        }
        if ($p['token_id'] !== null) {
            if ($p['upgrade_token_id'] !== null) {
                $db->run('UPDATE license_tokens SET plan_id = ? WHERE id = ? AND plan_id = ?', [(int) $p['upgrade_from_plan_id'], (int) $p['upgrade_token_id'], (int) $p['plan_id']]);
            } elseif ($p['renews_token_id'] !== null) {
                $plan = Plan::find((int) $p['plan_id']);
                $t = $db->one('SELECT expires_at FROM license_tokens WHERE id = ?', [(int) $p['token_id']]);
                $days = PlanTerms::daysFor($plan, $p['term_days'] !== null ? (int) $p['term_days'] : null);
                if ($days !== null && $t && $t['expires_at'] !== null) {
                    $new = PaymentRules::refundedExpiry($t['expires_at'], $days);
                    $db->run("UPDATE license_tokens SET expires_at = ?, status = IF(? <= UTC_TIMESTAMP() AND status = 'active', 'expired', status) WHERE id = ?", [$new, $new, (int) $p['token_id']]);
                }
            } else {
                $db->run("UPDATE license_tokens SET status = 'revoked' WHERE id = ?", [(int) $p['token_id']]);
            }
        }
        return true;
    }

    /** Admin button: refund through Paystack, then take the license back. @return ?string error, null on success */
    public static function refund(int $paymentId): ?string
    {
        $p = Database::conn()->one('SELECT * FROM payments WHERE id = ?', [$paymentId]);
        if (!$p || !PaymentRules::refundable($p)) {
            return 'This payment cannot be refunded (it is not paid, or was already refunded).';
        }
        if (($err = PaystackClient::refund((string) $p['reference'])) !== null) {
            return $err;
        }
        self::applyRefund((string) $p['reference']);
        return null;
    }

    public static function token(array $payment): ?string
    {
        return $payment['token_enc'] ? Crypto::decrypt((string) $payment['token_enc']) : null;
    }
}
