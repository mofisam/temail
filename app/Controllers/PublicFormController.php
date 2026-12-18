<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\SignupForm;
use App\Services\SignupFields;
use App\Services\SignupService;

/** PUBLIC sign-up pages (no login, no session, no cookies). */
final class PublicFormController extends Controller
{
    public function show(string $key): void
    {
        $f = $this->active($key);
        $this->page('public/form', ['title' => $f['name'], 'f' => $f, 'error' => null, 'old' => [], 'defs' => SignupFields::decode($f['extra_fields'] ?? null)]);
    }

    public function submit(string $key): void
    {
        $f = $this->active($key);
        // Hidden field that humans never see: bots fill it in. Pretend success so they learn nothing.
        if ((string) Request::post('website', '') !== '') {
            $this->done($f);
        }
        $old = ['email' => Request::str('email', 190), 'first_name' => Request::str('first_name', 100), 'last_name' => Request::str('last_name', 100)];
        $defs = SignupFields::decode($f['extra_fields'] ?? null);
        [$extra, $extraError] = SignupFields::collect($defs, $_POST);
        foreach ($defs as $d) {
            $old['x_' . $d['key']] = is_string($_POST['x_' . $d['key']] ?? null) ? mb_substr((string) $_POST['x_' . $d['key']], 0, 255) : '';
        }
        if ($extraError !== null) {
            http_response_code(422);
            $this->page('public/form', ['title' => $f['name'], 'f' => $f, 'error' => $extraError, 'old' => $old, 'defs' => $defs]);
        }
        $r = SignupService::subscribe($f, $old['email'], $old['first_name'], $old['last_name'], Request::ip(), $extra);
        switch ($r) {
            case 'ok':
                $this->done($f);
            case 'invalid':
                http_response_code(422);
                $this->page('public/form', ['title' => $f['name'], 'f' => $f, 'error' => 'Please enter a valid email address.', 'old' => $old, 'defs' => $defs]);
            case 'rate':
                http_response_code(429);
                $this->page('public/message', ['title' => 'Too many attempts', 'heading' => 'Please wait a little', 'text' => 'Too many sign-up attempts from your network. Try again in a few minutes.', 'ok' => false]);
            default:
                http_response_code(503);
                $this->page('public/message', ['title' => 'Unavailable', 'heading' => 'Sign-ups are unavailable', 'text' => 'Sorry, this sign-up form cannot accept new subscribers right now. Please try again later.', 'ok' => false]);
        }
    }

    /** GET: a button, so mail scanners that open links cannot confirm for the person. */
    public function confirmPage(string $token): void
    {
        $this->page('public/confirm', ['title' => 'Confirm subscription', 'token' => $token]);
    }

    public function confirm(string $token): void
    {
        $r = SignupService::confirm($token);
        $this->page('public/message', [
            'title' => $r['ok'] ? 'Subscribed' : 'Link problem', 'heading' => $r['ok'] ? 'You are subscribed' : 'Could not confirm',
            'text' => $r['message'], 'ok' => $r['ok'],
        ]);
    }

    private function done(array $f): never
    {
        $double = (int) $f['double_opt_in'] === 1;
        $this->page('public/message', [
            'title' => $double ? 'Check your email' : 'Subscribed',
            'heading' => $double ? 'Check your email' : 'You are subscribed',
            'text' => $double ? 'We sent you an email. Click the link inside to confirm your subscription.' : ($f['success_message'] ?: 'Thank you for subscribing!'),
            'ok' => true,
        ]);
    }

    private function active(string $key): array
    {
        $f = SignupForm::byKey($key);
        if (!$f || (int) $f['is_active'] !== 1) {
            $this->abort(404, 'This sign-up form is not available.');
        }
        return $f;
    }

    private function page(string $view, array $data): never
    {
        $this->view($view, $data, 'layouts/auth');
        exit;
    }
}
