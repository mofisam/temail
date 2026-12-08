<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\Plan;
use App\Services\PaymentRules;
use App\Services\PaymentService;
use App\Services\PaystackClient;

/** HOSTED EDITION ONLY. Public checkout: choose a plan, pay with Paystack, get the license token. */
final class BuyController extends Controller
{
    public function show(): void
    {
        $this->view('buy/index', [
            'title'   => 'Buy Temail',
            'wide'    => true,
            'plans'   => array_values(array_filter(Plan::active(), static fn($p) => (float) $p['price'] > 0)),
            'currency' => PaystackClient::currency(),
            'ready'   => PaystackClient::configured(),
            'picked'  => (int) Request::query('plan', 0),
        ], 'layouts/auth');
    }

    public function checkout(): void
    {
        $plan = Plan::find((int) Request::post('plan_id', 0));
        [$buyer, $err] = PaymentRules::parseCheckout((string) Request::post('name', ''), (string) Request::post('email', ''), Request::str('edition', 12));
        if ($buyer === null || !$plan) {
            flash('danger', $err ?? 'Choose a plan.');
            $this->back('buy', ['name' => Request::str('name', 120), 'email' => Request::str('email', 190), 'plan_id' => (string) Request::post('plan_id', ''), 'edition' => Request::str('edition', 12)]);
        }
        [$to, $err] = PaymentService::start($plan, $buyer['name'], $buyer['email'], $buyer['edition'], Request::ip(), null, Request::str('coupon', 40));
        if ($to === null) {
            flash('danger', (string) $err);
            $this->back('buy', ['name' => $buyer['name'], 'email' => $buyer['email'], 'plan_id' => (string) $plan['id'], 'edition' => $buyer['edition'], 'coupon' => Request::str('coupon', 40)]);
        }
        redirect($to);
    }

    /** Paystack sends the buyer here after paying. The secret key in the URL is the buyer's receipt. */
    public function receipt(string $key): void
    {
        header('Cache-Control: no-store');
        $p = PaymentService::byKey($key);
        if (!$p) {
            $this->abort(404, 'We could not find that payment.');
        }
        $state = PaymentService::done($p) ? 'paid' : null;
        $message = '';
        if ($state === null) {
            [$state, $message] = PaymentService::fulfil((string) $p['reference']);
            $p = PaymentService::byKey($key) ?? $p;
        }
        $this->view('buy/receipt', [
            'title' => 'Your Temail license', 'wide' => true,
            'p' => $p, 'state' => $state, 'message' => $message,
            'token' => $state === 'paid' ? PaymentService::token($p) : null,
            'renewed' => ($p['renews_token_id'] ?? $p['upgrade_token_id']) !== null ? \App\Models\LicenseToken::find((int) ($p['renews_token_id'] ?? $p['upgrade_token_id'])) : null,
            'plan' => Plan::find((int) $p['plan_id']),
            'receiptUrl' => site_base() . '/pay/return/' . $key,
        ], 'layouts/auth');
    }
}
