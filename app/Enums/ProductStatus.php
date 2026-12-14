<?php

namespace App\Enums;

/**
 * Visibility of a catalog record (products, product categories, brands). Stored as 1 / 0.
 */
enum ProductStatus: int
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
