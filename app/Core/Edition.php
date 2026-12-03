<?php
declare(strict_types=1);

namespace App\Core;

/** 'hosted' = the vendor's own site (admin, plans, tokens, license server). 'selfhosted' = a customer's copy. */
final class Edition
{
    private static ?string $override = null;

    public static function name(): string
    {
        if (self::$override !== null) {
            return self::$override;
        }
        static $name = null;
        if ($name === null) {
            $f = dirname(__DIR__) . '/edition.php';
            $v = is_file($f) ? require $f : 'hosted';
            $name = $v === 'selfhosted' ? 'selfhosted' : 'hosted';
        }
        return $name;
    }

    public static function selfHosted(): bool
    {
        return self::name() === 'selfhosted';
    }

    /** Tests only. */
    public static function force(?string $name): void
    {
        self::$override = $name;
    }
}
