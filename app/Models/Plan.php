<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Plan extends Model
{
    protected static string $table = 'plans';

    public static function active(): array
    {
        return static::where(['is_active' => 1], 'price ASC');
    }
}
