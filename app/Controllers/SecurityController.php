<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Auth;
use App\Services\Crypto;
use App\Services\SecurityEvents;
use App\Services\Totp;

/** Settings → Security: turn two-step sign-in on or off. Available to every signed-in person, members included. */
final class SecurityController extends Controller
{
    public function index(): void
    {
        $u = Auth::user();
        $pending = (string) Session::get('totp_pending', '');
        $left = count((array) json_decode((string) ($u['recovery_codes_json'] ?? '[]'), true));
        $this->view('settings/security', [
            'title' => 'Security', 'tab' => 'security', 'on' => !empty($u['totp_secret_enc']), 'left' => $left,
            'secret' => $pending, 'uri' => $pending !== '' ? Totp::uri($pending, (string) $u['email'], app_name()) : '',
            'codes' => Session::flashed('recovery_codes', null),
            'events' => $this->events((int) $u['id']),
        ]);
    }

    public function start(): void
    {
        if (!empty(Auth::user()['totp_secret_enc'])) {
            redirect('settings/security');
        }
        Session::set('totp_pending', Totp::newSecret());
        redirect('settings/security');
    }

    public function enable(): void
    {
        $u = Auth::user();
        $secret = (string) Session::get('totp_pending', '');
        if ($secret === '') {
            redirect('settings/security');
        }
        $step = Totp::verify($secret, Request::str('code', 20), time());
        if ($step === null) {
            flash('danger', 'That code did not match. Make sure the time on your phone is automatic, then try the newest code.');
            redirect('settings/security');
        }
        $codes = Totp::recoveryCodes();
        User::update((int) $u['id'], [
            'totp_secret_enc' => Crypto::encrypt($secret), 'totp_last_step' => $step,
            'recovery_codes_json' => json_encode(array_map([Totp::class, 'hashRecovery'], $codes)),
        ]);
        Session::forget('totp_pending');
        ActivityLog::log((int) $u['id'], 'auth.2fa_on', 'user', (int) $u['id']);
        Session::flashNext('recovery_codes', $codes);
        flash('success', 'Two-step sign-in is on.');
        redirect('settings/security');
    }

    public function signOutOthers(): void
    {
        $u = Auth::user();
        Auth::revokeOthers((int) $u['id']);
        ActivityLog::log((int) $u['id'], 'auth.signout_others', 'user', (int) $u['id']);
        flash('success', 'Every other device has been signed out. This browser stays signed in.');
        redirect('settings/security');
    }

    public function disable(): void
    {
        $u = Auth::user();
        if (!password_verify((string) Request::post('password', ''), $u['password_hash'])) {
            flash('danger', 'Your password is incorrect.');
            redirect('settings/security');
        }
        $secret = Crypto::decrypt((string) ($u['totp_secret_enc'] ?? ''));
        $okCode = $secret !== null && Totp::verify($secret, Request::str('code', 20), time(), $u['totp_last_step'] !== null ? (int) $u['totp_last_step'] : null) !== null;
        $okRecovery = !$okCode && Totp::useRecovery((array) json_decode((string) ($u['recovery_codes_json'] ?? '[]'), true), Request::str('code', 20)) !== null;
        if (!$okCode && !$okRecovery) {
            flash('danger', 'That code did not work.');
            redirect('settings/security');
        }
        User::update((int) $u['id'], ['totp_secret_enc' => null, 'totp_last_step' => null, 'recovery_codes_json' => null]);
        ActivityLog::log((int) $u['id'], 'auth.2fa_off', 'user', (int) $u['id']);
        flash('success', 'Two-step sign-in is off.');
        redirect('settings/security');
    }

    /** The person's own last sign-ins and security changes. */
    private function events(int $userId): array
    {
        $in = implode(',', array_fill(0, count(SecurityEvents::actions()), '?'));
        return \App\Core\Database::conn()->all(
            "SELECT action, ip_address, created_at FROM activity_logs WHERE user_id = ? AND action IN ($in) ORDER BY id DESC LIMIT 15",
            array_merge([$userId], SecurityEvents::actions())
        );
    }
}
