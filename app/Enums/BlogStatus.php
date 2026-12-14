<?php

namespace App\Enums;

/**
 * Visibility of a blog or a blog category on the website.
 */
enum BlogStatus: string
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
