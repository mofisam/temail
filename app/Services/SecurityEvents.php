<?php
declare(strict_types=1);

namespace App\Services;

/** Plain-language names for the sign-in and security entries in activity_logs. */
final class SecurityEvents
{
    private const LABELS = [
        'auth.login'              => ['Signed in', 'success'],
        'auth.login_failed'       => ['Wrong password entered', 'warning'],
        'auth.2fa_failed'         => ['Wrong two-step code entered', 'warning'],
        'auth.locked'             => ['Account locked after too many wrong passwords', 'danger'],
        'auth.password_change'    => ['Password changed', 'info'],
        'auth.signout_others'     => ['Signed out of all other devices', 'info'],
        'auth.password_reset'     => ['Password reset with an emailed link', 'info'],
        'auth.2fa_on'             => ['Two-step sign-in turned on', 'info'],
        'auth.2fa_off'            => ['Two-step sign-in turned off', 'info'],
        'auth.recovery_code_used' => ['Signed in with a recovery code', 'warning'],
    ];

    /** @return string[] actions worth showing to the account's own person */
    public static function actions(): array
    {
        return array_keys(self::LABELS);
    }

    /** @return array{0:string,1:string} [text, bootstrap colour] */
    public static function describe(string $action): array
    {
        return self::LABELS[$action] ?? [$action, 'secondary'];
    }
}
