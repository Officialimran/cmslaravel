<?php

namespace App\Enums;

/**
 * How a product-level discount is expressed.
 */
enum DiscountType: string
{
    case Fixed = 'fixed';
    case Percentage = 'percentage';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
