<?php

namespace App\Services\Pricing;

use App\Enums\DiscountType;

/**
 * The result of pricing one product or variation: the base price, the product-level
 * discount applied to it and the final selling price. Immutable; amounts in minor units.
 */
final readonly class PriceBreakdown
{
    public function __construct(
        public int $baseMinor,
        public int $discountMinor,
        public ?DiscountType $discountType = null,
        public ?string $discountValue = null,
    ) {}

    public function finalMinor(): int
    {
        return $this->baseMinor - $this->discountMinor;
    }

    public function isDiscounted(): bool
    {
        return $this->discountMinor > 0;
    }

    public function base(): string
    {
        return Money::fromMinor($this->baseMinor);
    }

    public function discount(): string
    {
        return Money::fromMinor($this->discountMinor);
    }

    public function final(): string
    {
        return Money::fromMinor($this->finalMinor());
    }

    /**
     * Whole-number percentage saved, for "-20%" badges.
     */
    public function savingsPercent(): int
    {
        return $this->baseMinor > 0 ? (int) round($this->discountMinor * 100 / $this->baseMinor) : 0;
    }

    /**
     * @return array{base_price: string, discount_amount: string, final_price: string, is_discounted: bool, savings_percent: int}
     */
    public function toArray(): array
    {
        return [
            'base_price' => $this->base(),
            'discount_amount' => $this->discount(),
            'final_price' => $this->final(),
            'is_discounted' => $this->isDiscounted(),
            'savings_percent' => $this->savingsPercent(),
        ];
    }
}
