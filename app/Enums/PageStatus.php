<?php

namespace App\Enums;

/**
 * Visibility of a page on the website.
 */
enum PageStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
