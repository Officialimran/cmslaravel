<?php

namespace App\Enums;

/**
 * What a free shipping method needs before it is offered.
 */
enum FreeShippingRequirement: string
{
    case None = 'none';
    case MinAmount = 'min_amount';
    case Coupon = 'coupon';
    case MinAmountOrCoupon = 'min_amount_or_coupon';

    public function label(): string
    {
        return match ($this) {
            self::None => 'No requirement',
            self::MinAmount => 'A minimum order amount',
            self::Coupon => 'A free shipping coupon',
            self::MinAmountOrCoupon => 'A minimum order amount or a free shipping coupon',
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
