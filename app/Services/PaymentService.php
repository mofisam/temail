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
    public static function start(array $plan, string $name, string $email, string $edition, string $ip): array
    {
        if (!PaystackClient::configured()) {
            return [null, 'Online payment is not switched on yet. Please contact us to buy.'];
        }
        if ((float) $plan['price'] <= 0 || (int) $plan['is_active'] !== 1) {
            return [null, 'That plan cannot be bought online.'];
        }
        $db = Database::conn();
        $recent = (int) $db->value("SELECT COUNT(*) FROM payments WHERE ip_address = ? AND created_at > ?", [$ip, gmdate('Y-m-d H:i:s', time() - 3600)]);
        if ($recent >= self::MAX_PENDING_PER_IP_HOUR) {
            return [null, 'Too many checkout attempts. Try again in an hour.'];
        }
        $ref = PaymentRules::newReference();
        $key = bin2hex(random_bytes(16));
        $minor = PaymentRules::toMinor($plan['price']);
        $cur = PaystackClient::currency();
        $db->run(
            'INSERT INTO payments (reference, access_key, email, buyer_name, plan_id, edition, amount_minor, currency, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ref, $key, $email, $name, (int) $plan['id'], $edition, $minor, $cur, $ip]
        );
        [$urlOut, $err] = PaystackClient::initialize($email, $minor, $cur, $ref, site_base() . '/pay/return/' . $key, [
            'plan' => $plan['name'], 'edition' => $edition, 'buyer' => $name,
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
        $db = Database::conn();
        $p = $db->one('SELECT * FROM payments WHERE reference = ?', [$reference]);
        if (!$p) {
            return ['failed', 'Unknown payment.'];
        }
        if ($p['status'] === 'paid' && $p['token_enc']) {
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
        $lock = 'temail_pay_' . substr(md5($reference), 0, 20);
        if ((int) $db->value('SELECT GET_LOCK(?, 10)', [$lock]) !== 1) {
            return ['pending', 'Still confirming your payment. Refresh in a moment.'];
        }
        try {
            $row = $db->one('SELECT * FROM payments WHERE reference = ?', [$reference]);
            if ($row['status'] === 'paid' && $row['token_enc']) {
                return ['paid', 'Payment received.'];
            }
            $plan = Plan::find((int) $row['plan_id']);
            $raws = HostedLicense::create([
                'plan_id' => (int) $row['plan_id'], 'grant_type' => 'paid', 'edition' => $row['edition'], 'quantity' => 1,
                'issued_to' => $row['buyer_name'] . ' <' . $row['email'] . '>', 'payment_ref' => $reference,
                'max_activations' => 1, 'notes' => 'Paystack ' . ($plan['name'] ?? ''), 'created_by' => null,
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

    public static function token(array $payment): ?string
    {
        return $payment['token_enc'] ? Crypto::decrypt((string) $payment['token_enc']) : null;
    }
}
