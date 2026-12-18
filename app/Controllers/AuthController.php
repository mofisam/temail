<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth;
use App\Services\LicenseService;

final class AuthController extends Controller
{
    public function home(): void
    {
        redirect(Auth::check() ? 'dashboard' : 'login');
    }

    public function showLogin(): void
    {
        $this->view('auth/login', [
            'title'    => 'Sign in',
            'canRegister' => Setting::get('registration_open', '0') === '1',
        ], 'layouts/auth');
    }

    public function login(): void
    {
        $email = Request::str('email', 190);
        $password = (string) Request::post('password', '');

        [$ok, $message] = Auth::attempt($email, $password);
        if (!$ok) {
            flash('danger', $message);
            $this->back('login', ['email' => $email]);
        }
        redirect($message === 'mfa' ? 'login/2fa' : 'dashboard');
    }

    public function showForgot(): void
    {
        $this->view('auth/forgot', ['title' => 'Forgot password', 'sent' => (bool) Session::flashed('reset_sent', false)], 'layouts/auth');
    }

    public function forgot(): void
    {
        $email = strtolower(Request::str('email', 190));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            \App\Services\PasswordReset::request($email, Request::ip());
        }
        Session::flashNext('reset_sent', true); // same answer whether or not the account exists
        redirect('forgot-password');
    }

    public function showReset(string $token): void
    {
        $u = \App\Services\PasswordReset::lookup($token);
        $this->view('auth/reset', ['title' => 'Choose a new password', 'valid' => $u !== null, 'token' => $token, 'twoStep' => $u !== null && !empty($u['totp_secret_enc'])], 'layouts/auth');
    }

    public function reset(string $token): void
    {
        $new = (string) Request::post('password', '');
        if ($new !== (string) Request::post('password_confirm', '')) {
            flash('danger', 'The two passwords do not match.');
            redirect('reset-password/' . $token);
        }
        if (($err = Auth::passwordError($new)) !== null) {
            flash('danger', $err);
            redirect('reset-password/' . $token);
        }
        if (!\App\Services\PasswordReset::complete($token, $new)) {
            flash('danger', 'This link has expired or was already used. Ask for a new one.');
            redirect('forgot-password');
        }
        flash('success', 'Your password was changed and you were signed out everywhere. Sign in with the new one.');
        redirect('login');
    }

    public function showMfa(): void
    {
        if (!Auth::mfaPending()) {
            redirect('login');
        }
        $this->view('auth/mfa', ['title' => 'Two-step sign-in'], 'layouts/auth');
    }

    public function mfa(): void
    {
        [$ok, $message] = Auth::completeMfa(Request::str('code', 40));
        if (!$ok) {
            if ($message === 'expired') {
                flash('danger', 'Sign-in timed out or too many wrong codes. Start again.');
                redirect('login');
            }
            flash('danger', $message);
            redirect('login/2fa');
        }
        redirect('dashboard');
    }

    public function showRegister(): void
    {
        if (Setting::get('registration_open', '0') !== '1') {
            flash('info', 'Registration is closed. Contact the vendor for access.');
            redirect('login');
        }
        $this->view('auth/register', ['title' => 'Create account'], 'layouts/auth');
    }

    public function register(): void
    {
        if (Setting::get('registration_open', '0') !== '1') {
            redirect('login');
        }

        $name = Request::str('name', 120);
        $email = strtolower(Request::str('email', 190));
        $password = (string) Request::post('password', '');
        $confirm = (string) Request::post('password_confirm', '');
        $token = Request::str('token', 60);
        $company = Request::str('company', 120);
        $keep = ['name' => $name, 'email' => $email, 'token' => $token, 'company' => $company];

        $error = null;
        if (mb_strlen($name) < 2) {
            $error = 'Please enter your name.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif ($password !== $confirm) {
            $error = 'The two passwords do not match.';
        } elseif (($pe = Auth::passwordError($password)) !== null) {
            $error = $pe;
        } elseif (!LicenseService::looksValid($token)) {
            $error = 'Enter a valid license token (format TM-XXXXX-XXXXX-XXXXX-XXXXX).';
        } elseif (User::findByEmail($email) !== null) {
            $error = 'An account with this email already exists.';
        }
        if ($error !== null) {
            flash('danger', $error);
            $this->back('register', $keep);
        }

        $db = Database::conn();
        $db->begin();
        try {
            $userId = User::insert([
                'name'          => $name,
                'company'       => $company !== '' ? $company : null,
                'email'         => $email,
                'password_hash' => Auth::hashPassword($password),
                'role'          => 'owner',
                'status'        => 'active',
                'timezone'      => Setting::get('default_timezone', 'Africa/Lagos'),
            ]);
            [$ok, $message] = LicenseService::activate($userId, $token);
            if (!$ok) {
                $db->rollback(); // also undoes the user row
                flash('danger', $message);
                $this->back('register', $keep);
            }
            $db->commit();
        } catch (\mysqli_sql_exception $e) {
            $db->rollback();
            if ($e->getCode() === 1062) {
                flash('danger', 'An account with this email already exists.');
                $this->back('register', $keep);
            }
            throw $e;
        }

        Auth::login($userId);
        ActivityLog::log($userId, 'auth.register', 'user', $userId);
        flash('success', 'Welcome! Your account is ready and your license is active.');
        redirect('dashboard');
    }

    public function logout(): void
    {
        Auth::logout();
        // Session was destroyed, so start a fresh one just to carry the message.
        \App\Core\Session::start();
        flash('info', 'You have been signed out.');
        redirect('login');
    }
}
