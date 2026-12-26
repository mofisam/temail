<?php
declare(strict_types=1);

namespace App\Services;

/** Pure rules for "forgot password" links. */
final class ResetRules
{
    public const TTL_MINUTES = 60;
    public const MAX_PER_USER_HOUR = 3;
    public const MAX_PER_IP_HOUR = 10;

    /** @return array{0:string,1:string} [token for the link, hash to store] */
    public static function newToken(): array
    {
        $t = bin2hex(random_bytes(32));
        return [$t, self::hash($t)];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function looksValid(string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9]{64}$/', $token);
    }

    /** Is this stored row still usable? */
    public static function usable(?array $row, int $now): bool
    {
        return $row !== null && $row['used_at'] === null && strtotime($row['expires_at'] . ' UTC') > $now;
    }

    /** May another link be sent? Silent limits: the person is never told, so the form cannot be used to probe accounts. */
    public static function mayRequest(int $sentToUserLastHour, int $fromIpLastHour): bool
    {
        return $sentToUserLastHour < self::MAX_PER_USER_HOUR && $fromIpLastHour < self::MAX_PER_IP_HOUR;
    }

    /** @return array{subject:string,text:string,html:string} written in $lang (the person's language; English when none) */
    public static function mail(string $name, string $link, string $app, ?string $lang = null): array
    {
        $min = self::TTL_MINUTES;
        $t = static fn(string $k, array $v = []): string => Lang::tr($k, $v + ['app' => $app, 'min' => $min, 'name' => $name], $lang);
        $text = $t('Hi :name,') . "\n\n" . $t('Someone asked to reset the password for your :app account. To choose a new one, open this link within :min minutes:') . "\n\n$link\n\n" . $t('If it was not you, ignore this email: your password stays the same.') . "\n";
        $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $html = '<p>' . $h($t('Hi :name,')) . '</p><p>' . $h($t('Someone asked to reset the password for your :app account.')) . '</p><p><a href="' . $h($link)
            . '">' . $h($t('Choose a new password')) . '</a><br>' . $h($t('This link works for :min minutes and only once.')) . '</p><p>' . $h($t('If it was not you, ignore this email: your password stays the same.')) . '</p>';
        return ['subject' => $t('Reset your :app password'), 'text' => $text, 'html' => $html];
    }
}
