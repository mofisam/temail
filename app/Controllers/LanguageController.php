<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\Auth;
use App\Services\Lang;

/** Switch the interface language: remembered in a cookie, and on the account when signed in. */
final class LanguageController extends Controller
{
    public function switch(string $code): void
    {
        $code = strtolower($code);
        if (!Lang::supported($code)) {
            $this->abort(404, 'Unknown language.');
        }
        setcookie(Lang::COOKIE, $code, ['expires' => time() + 31536000, 'path' => '/', 'secure' => Request::isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
        try {
            if (session_status() === PHP_SESSION_ACTIVE && ($u = Auth::user()) !== null) {
                \App\Models\User::update((int) $u['id'], ['language' => $code]);
            }
        } catch (\Throwable) {
            // the cookie is enough
        }
        $back = Lang::safeBack($_SERVER['HTTP_REFERER'] ?? null, (string) ($_SERVER['HTTP_HOST'] ?? ''));
        $base = rtrim(Request::base(), '/');
        redirect($back !== '' ? ($base !== '' && str_starts_with($back, $base . '/') ? substr($back, strlen($base) + 1) : ltrim($back, '/')) : '');
    }
}
