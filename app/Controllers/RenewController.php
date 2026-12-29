<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\LicenseToken;
use App\Models\Plan;
use App\Models\PlanTerm;
use App\Services\PlanTerms;
use App\Services\Auth;
use App\Services\HostedLicense;
use App\Services\PaymentRules;
use App\Services\PaymentService;
use App\Services\PaystackClient;

/**
 * HOSTED EDITION ONLY. Renew a license by paying, without entering a new token.
 *  - signed-in hosted customer: /license/renew (uses their own license)
 *  - self-hosted customer: their copy posts the token to /renew (or they paste it); the same token is extended
 */
final class RenewController extends Controller
{
    // ---------------------------------------------------------------- signed-in customer on temailbox.com
    public function account(): void
    {
        $u = $this->owner();
        $t = $u['license_token_id'] ? LicenseToken::find((int) $u['license_token_id']) : null;
        $this->page($t, 'license/renew', $u['name'], $u['email'], null, 'layouts/app');
    }

    public function accountPay(): void
    {
        $u = $this->owner();
        $t = $u['license_token_id'] ? LicenseToken::find((int) $u['license_token_id']) : null;
        $this->pay($t, 'license/renew', (string) $u['name'], (string) $u['email']);
    }

    // ---------------------------------------------------------------- upgrade a running license to a bigger plan (hosted customers)
    public function upgrade(): void
    {
        $u = $this->owner();
        $t = $u['license_token_id'] ? LicenseToken::find((int) $u['license_token_id']) : null;
        $old = $t ? Plan::find((int) $t['plan_id']) : null;
        $options = [];
        foreach (Plan::active() as $p) {
            [$minor, $err, $days] = PaymentRules::upgradeQuote($t, $old, $p, time());
            if ($minor !== null) {
                $options[] = ['plan' => $p, 'minor' => $minor];
            }
        }
        [, $whyNot, $days] = $t ? PaymentRules::upgradeQuote($t, $old, ['id' => 0, 'price' => 1e9, 'duration_days' => 1], time()) : [null, 'No license was found.', 0];
        $this->view('buy/upgrade', [
            'title' => 'Upgrade your plan', 'wide' => true, 't' => $t, 'plan' => $old, 'options' => $options, 'days' => $days,
            'why' => $options ? '' : (string) $whyNot, 'ready' => PaystackClient::configured(), 'currency' => PaystackClient::currency(),
        ]);
    }

    public function upgradePay(): void
    {
        $u = $this->owner();
        $t = $u['license_token_id'] ? LicenseToken::find((int) $u['license_token_id']) : null;
        $plan = Plan::find((int) Request::post('plan_id', 0));
        if (!$t || !$plan) {
            flash('danger', 'Choose a plan to upgrade to.');
            redirect('license/upgrade');
        }
        [$to, $err] = PaymentService::startUpgrade($plan, $t, (string) $u['name'], (string) $u['email'], Request::ip());
        if ($to === null) {
            flash('danger', (string) $err);
            redirect('license/upgrade');
        }
        redirect($to);
    }

    // ---------------------------------------------------------------- self-hosted customer (public page)
    public function form(): void
    {
        $this->view('buy/renew_find', ['title' => 'Renew your license', 'wide' => true, 'token' => ''], 'layouts/auth');
    }

    /** Step 1: find the license from the token (posted by the customer's own copy, or pasted). */
    public function find(): void
    {
        $raw = HostedLicense::normalize(Request::str('token', 60));
        $t = HostedLicense::looksValid($raw) ? LicenseToken::firstWhere(['token_hash' => HostedLicense::hash($raw)]) : null;
        if (!$t) {
            flash('danger', 'We could not find that token. Check it and try again.');
            $this->view('buy/renew_find', ['title' => 'Renew your license', 'wide' => true, 'token' => Request::str('token', 60)], 'layouts/auth');
            return;
        }
        $this->page($t, 'renew/checkout', '', '', $raw, 'layouts/auth');
    }

    public function payPublic(): void
    {
        $raw = HostedLicense::normalize(Request::str('token', 60));
        $t = HostedLicense::looksValid($raw) ? LicenseToken::firstWhere(['token_hash' => HostedLicense::hash($raw)]) : null;
        $this->pay($t, 'renew', Request::str('name', 120), Request::str('email', 190), $raw);
    }

    // ---------------------------------------------------------------- shared
    private function page(?array $t, string $action, string $name, string $email, ?string $raw, string $layout): void
    {
        [$ok, $why] = PaymentRules::renewable($t);
        $plans = array_values(array_filter(Plan::active(), static fn($p) => (float) $p['price'] > 0 && $p['duration_days'] !== null));
        $terms = PlanTerm::forPlans(array_map(static fn($p) => (int) $p['id'], $plans));
        $lengths = [];
        foreach ($plans as $p) {
            $lengths[(int) $p['id']] = PlanTerms::options($p, $terms[(int) $p['id']] ?? []);
        }
        $this->view('buy/renew', [
            'lengths' => $lengths,
            'title' => 'Renew your license', 'wide' => true, 'appLayout' => $layout,
            't' => $t, 'plan' => $t ? Plan::find((int) $t['plan_id']) : null, 'plans' => $plans,
            'canRenew' => $ok, 'why' => $why, 'ready' => PaystackClient::configured(), 'currency' => PaystackClient::currency(),
            'action' => $action, 'raw' => $raw, 'name' => $name, 'email' => $email,
        ], $layout);
    }

    private function pay(?array $t, string $back, string $name, string $email, ?string $raw = null): void
    {
        [$ok, $why] = PaymentRules::renewable($t);
        [$buyer, $err] = PaymentRules::parseCheckout($name, $email, (string) ($t['edition'] ?? 'hosted'));
        $plan = Plan::find((int) Request::post('plan_id', 0));
        if (!$ok || !$t) {
            flash('danger', $why);
        } elseif ($buyer === null) {
            flash('danger', (string) $err);
        } elseif (!$plan || $plan['duration_days'] === null) {
            flash('danger', 'Choose a plan to renew with.');
        } else {
            [$to, $err] = PaymentService::start($plan, $buyer['name'], $buyer['email'], (string) $t['edition'], Request::ip(), (int) $t['id'], Request::str('coupon', 40), BuyController::termChoice((int) $plan['id']));
            if ($to !== null) {
                redirect($to);
            }
            flash('danger', (string) $err);
        }
        if ($raw !== null) { // public flow: show the page again (the token must not travel in a URL)
            $this->page($t, 'renew/checkout', $name, $email, $raw, 'layouts/auth');
            return;
        }
        redirect($back);
    }

    private function owner(): array
    {
        $u = Auth::user();
        if ($u === null || $u['owner_id'] !== null || $u['role'] !== 'owner') {
            $this->abort(403, 'Only the account owner can renew the license.');
        }
        return $u;
    }
}
