<?php

namespace App\Enums;

/**
 * Percentage and fixed coupons discount eligible items; free shipping coupons unlock free shipping methods.
 */
enum CouponType: string
{
    case Percentage = 'percentage';
    case FixedCart = 'fixed_cart';
    case FreeShipping = 'free_shipping';

    public function label(): string
    {
        return match ($this) {
            self::Percentage => 'Percentage discount',
            self::FixedCart => 'Fixed amount discount',
            self::FreeShipping => 'Free shipping',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
