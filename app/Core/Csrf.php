<?php
declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        $t = Session::get('_csrf');
        if (!is_string($t) || $t === '') {
            $t = bin2hex(random_bytes(32));
            Session::set('_csrf', $t);
        }
        return $t;
    }

    /** Validates POST field "_csrf" or the X-CSRF-Token header. */
    public static function valid(): bool
    {
        $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $known = Session::get('_csrf');
        return is_string($sent) && is_string($known) && $known !== '' && hash_equals($known, $sent);
    }
}
