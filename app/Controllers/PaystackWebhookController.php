<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\PaymentRules;
use App\Services\PaymentService;
use App\Services\PaystackClient;

/** HOSTED EDITION ONLY. POST /api/paystack/webhook. Set this URL in Paystack Dashboard > Settings > API Keys & Webhooks. */
final class PaystackWebhookController extends Controller
{
    public function handle(): void
    {
        $raw = (string) file_get_contents('php://input', false, null, 0, 65537);
        $sig = (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '');
        if (strlen($raw) > 65536 || !PaymentRules::webhookSignatureOk($raw, $sig, PaystackClient::secretKey())) {
            $this->json(['ok' => false], 401);
        }
        $ev = json_decode($raw, true);
        if (is_array($ev) && ($ev['event'] ?? '') === 'charge.success' && is_string($ev['data']['reference'] ?? null)) {
            [$state] = PaymentService::fulfil($ev['data']['reference']);
            if ($state === 'pending') {
                $this->json(['ok' => false], 503); // ask Paystack to retry
            }
        }
        // Paystack says the refund went through (started here or in the Paystack dashboard): take the license back.
        if (is_array($ev) && ($ev['event'] ?? '') === 'refund.processed') {
            $ref = (string) ($ev['data']['transaction_reference'] ?? $ev['data']['transaction']['reference'] ?? '');
            if ($ref !== '') {
                PaymentService::applyRefund($ref);
            }
        }
        $this->json(['ok' => true]);
    }
}
