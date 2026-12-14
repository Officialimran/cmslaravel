<?php

namespace App\Enums;

/**
 * A simple product has one price and one stock level; a variable product sells
 * color / size variations, each with its own SKU, stock and price.
 */
enum ProductType: string
{
    case Simple = 'simple';
    case Variable = 'variable';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
