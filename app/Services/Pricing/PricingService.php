<?php

namespace App\Services\Pricing;

use App\Enums\DiscountType;
use App\Models\Product;
use App\Models\ProductVariation;
use Carbon\CarbonInterface;

/**
 * The single source of truth for selling prices, used by the admin panel, the storefront,
 * the cart, checkout, orders, invoices and reports.
 *
 * Rules:
 * - The base price is the product's regular price (simple) or the variation's price (variable).
 * - A product-level discount applies only while its window is open (start ≤ now ≤ end; open-ended
 *   when a bound is missing) and only when its value is positive.
 * - Variations inherit the product's discount, calculated on each variation's own price.
 * - Percentage: base × value / 100, rounded half up to the minor unit. Fixed: the value itself.
 * - The discount is capped at the base price, so a final price is never negative.
 * - Prices submitted by clients are never used: callers pass models loaded from the database.
 */
class PricingService
{
    /**
     * The product's discount when it is valid at the given moment (now by default).
     *
     * @return array{type: DiscountType, value: string, starts_at: CarbonInterface|null, ends_at: CarbonInterface|null}|null
     */
    public function activeDiscount(Product $product, ?CarbonInterface $at = null): ?array
    {
        $at ??= now();

        if ($product->discount_type === null || Money::toMinor($product->discount_value) <= 0) {
            return null;
        }

        if ($product->discount_starts_at !== null && $product->discount_starts_at->greaterThan($at)) {
            return null;
        }

        if ($product->discount_ends_at !== null && $product->discount_ends_at->lessThan($at)) {
            return null;
        }

        return [
            'type' => $product->discount_type,
            'value' => (string) $product->discount_value,
            'starts_at' => $product->discount_starts_at,
            'ends_at' => $product->discount_ends_at,
        ];
    }

    /**
     * Price of a simple product (or the base product price of any product).
     */
    public function forProduct(Product $product, ?CarbonInterface $at = null): PriceBreakdown
    {
        return $this->applyProductDiscount($product, Money::toMinor($product->regular_price), $at);
    }

    /**
     * Price of one variation with the parent product's discount inherited.
     */
    public function forVariation(ProductVariation $variation, ?Product $product = null, ?CarbonInterface $at = null): PriceBreakdown
    {
        $product ??= $variation->product;

        return $this->applyProductDiscount($product, Money::toMinor($variation->price), $at);
    }

    /**
     * Price of whatever a customer would buy: the variation when given, else the product.
     */
    public function forPurchasable(Product $product, ?ProductVariation $variation = null, ?CarbonInterface $at = null): PriceBreakdown
    {
        return $variation !== null ? $this->forVariation($variation, $product, $at) : $this->forProduct($product, $at);
    }

    /**
     * Lowest and highest selling price of a product. For a variable product the bounds come
     * from its variation prices (the discount is monotonic, so the bounds stay the bounds).
     * Uses loaded variations, or "variations_min_price" / "variations_max_price" aggregates.
     *
     * @return array{min: PriceBreakdown, max: PriceBreakdown}|null
     */
    public function priceRange(Product $product, ?CarbonInterface $at = null): ?array
    {
        if (! $product->isVariable()) {
            $price = $this->forProduct($product, $at);

            return ['min' => $price, 'max' => $price];
        }

        if ($product->relationLoaded('variations')) {
            $prices = $product->variations->map(fn (ProductVariation $variation): int => Money::toMinor($variation->price));
            [$min, $max] = [$prices->min(), $prices->max()];
        } else {
            $min = $product->getAttribute('variations_min_price');
            $max = $product->getAttribute('variations_max_price');
            [$min, $max] = [$min === null ? null : Money::toMinor($min), $max === null ? null : Money::toMinor($max)];
        }

        if ($min === null || $max === null) {
            return null;
        }

        return [
            'min' => $this->applyProductDiscount($product, $min, $at),
            'max' => $this->applyProductDiscount($product, $max, $at),
        ];
    }

    /**
     * Pure calculation: a discount of the given type and value applied to a base amount.
     */
    public function calculate(int $baseMinor, ?DiscountType $type, string|int|float|null $value): PriceBreakdown
    {
        $baseMinor = max(0, $baseMinor);

        if ($type === null || Money::toMinor($value) <= 0) {
            return new PriceBreakdown($baseMinor, 0);
        }

        $discountMinor = match ($type) {
            DiscountType::Percentage => $this->percentageOf($baseMinor, (string) $value),
            DiscountType::Fixed => Money::toMinor($value),
        };

        return new PriceBreakdown($baseMinor, min($discountMinor, $baseMinor), $type, Money::fromMinor(Money::toMinor($value)));
    }

    private function applyProductDiscount(Product $product, int $baseMinor, ?CarbonInterface $at): PriceBreakdown
    {
        $discount = $this->activeDiscount($product, $at);

        return $discount === null
            ? new PriceBreakdown(max(0, $baseMinor), 0)
            : $this->calculate($baseMinor, $discount['type'], $discount['value']);
    }

    /**
     * base × percent / 100, rounded half up. The percentage is read with two decimals and
     * capped at 100, so the arithmetic stays in integers: base × (percent × 100) / 10 000.
     */
    private function percentageOf(int $baseMinor, string $percent): int
    {
        $basisPoints = min(Money::toMinor($percent), 10_000);

        return intdiv($baseMinor * $basisPoints + 5_000, 10_000);
    }
}
