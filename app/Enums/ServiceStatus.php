<?php

namespace App\Enums;

/**
 * Visibility of a service on the website. Stored as 1 / 0, like service categories.
 */
enum ServiceStatus: int
{
    case Active = 1;
    case Inactive = 0;

    /**
     * @return list<int>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
