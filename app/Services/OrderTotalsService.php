<?php

namespace App\Services;

use App\Enums\CouponType;
use App\Enums\TaxBasis;
use App\Models\Coupon;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Pricing\Money;

/**
 * Works out every total of a cart or order from priced lines (integer minor units).
 *
 * Order of calculation:
 * 1. Product discounts are already in the line totals (PricingService).
 * 2. The coupon discounts the eligible lines (CouponService), shared out per line.
 * 3. Shipping comes from the chosen method of the address's zone; free shipping minimums are
 *    checked against the items total after the coupon.
 * 4. Tax is worked out per line on (line total − coupon share) with the rate for the product's
 *    tax class at the tax address. With tax-inclusive prices the tax is contained in that amount;
 *    otherwise it is added. Shipping is priced without tax and taxed with the shipping tax class.
 *
 * grand total = subtotal − coupon + shipping + shipping tax + item tax (only when prices exclude tax)
 *
 * @phpstan-import-type PricedLine from CartService
 * @phpstan-import-type ShippingRate from ShippingService
 *
 * @phpstan-type TotalsContext array{coupon?: Coupon|null, shipping_address?: array<string, mixed>|null, billing_address?: array<string, mixed>|null, shipping_method_id?: int|null, user?: User|null, email?: string|null}
 * @phpstan-type LineTotals array{coupon_discount: int, tax_rate: string, tax_label: string|null, tax_amount: int}
 * @phpstan-type Totals array{items_count: int, subtotal: int, discount_total: int, coupon_discount: int, shipping_total: int, shipping_tax: int, items_tax: int, tax_total: int, grand_total: int, prices_include_tax: bool, lines: array<int|string, LineTotals>, coupon: Coupon|null, coupon_issue: string|null, shipping_enabled: bool, shipping_rates: list<ShippingRate>, shipping_method: ShippingMethod|null, shipping_issue: string|null}
 */
class OrderTotalsService
{
    public function __construct(
        private readonly CouponService $coupons,
        private readonly ShippingService $shipping,
        private readonly TaxService $tax,
        private readonly StoreSettingsService $settings,
    ) {}

    /**
     * @param  array<int|string, PricedLine>  $lines
     * @param  TotalsContext  $context
     * @return Totals
     */
    public function calculate(array $lines, array $context = []): array
    {
        $settings = $this->settings->all();
        $subtotal = array_sum(array_column($lines, 'line_total'));

        // Coupon.
        $coupon = $context['coupon'] ?? null;
        $couponIssue = null;
        $allocation = [];

        if ($coupon !== null) {
            $couponIssue = $lines === [] ? 'Your cart is empty.' : $this->coupons->issue($coupon, $lines, $context['user'] ?? null, $context['email'] ?? null);

            if ($couponIssue === null) {
                $allocation = $this->coupons->allocate($coupon, $lines);
            } else {
                $coupon = null;
            }
        }

        $couponDiscount = array_sum($allocation);

        // Shipping.
        $shippingAddress = $this->location($context['shipping_address'] ?? null);
        $rates = [];
        $method = null;
        $shippingIssue = null;
        $shippingCost = 0;

        if ($settings['shipping_enabled'] && $lines !== []) {
            $rates = $this->shipping->ratesFor($lines, $shippingAddress, $subtotal - $couponDiscount, $coupon?->type === CouponType::FreeShipping);
            $chosen = $context['shipping_method_id'] ?? null;
            $rate = $chosen !== null
                ? collect($rates)->first(fn (array $rate): bool => $rate['method']->id === (int) $chosen)
                : ($rates[0] ?? null);

            if ($rates === []) {
                $shippingIssue = 'We do not deliver to this address yet.';
            } elseif ($rate === null) {
                $shippingIssue = 'The chosen delivery option is not available for this order.';
            } else {
                $method = $rate['method'];
                $shippingCost = $rate['cost'];
            }
        }

        // Tax.
        $inclusive = $settings['prices_include_tax'];
        $taxAddress = $this->settings->taxBasis() === TaxBasis::Billing && ($context['billing_address'] ?? null) !== null
            ? $this->location($context['billing_address'])
            : $shippingAddress;
        $lineTotals = [];
        $itemsTax = 0;

        foreach ($lines as $key => $line) {
            $share = $allocation[$key] ?? 0;
            $rate = $settings['tax_enabled'] ? $this->tax->rateFor($line['product']->tax_class, $taxAddress) : null;
            $taxAmount = $rate !== null ? $this->tax->taxOn($line['line_total'] - $share, (string) $rate->rate, $inclusive) : 0;
            $itemsTax += $taxAmount;

            $lineTotals[$key] = [
                'coupon_discount' => $share,
                'tax_rate' => $rate !== null ? (string) $rate->rate : '0.0000',
                'tax_label' => $rate?->name,
                'tax_amount' => $taxAmount,
            ];
        }

        $shippingTax = 0;

        if ($settings['tax_enabled'] && $method !== null && $method->is_taxable && $shippingCost > 0) {
            $rate = $this->tax->rateFor($settings['shipping_tax_class'], $taxAddress);
            $shippingTax = $rate !== null && $rate->applies_to_shipping ? $this->tax->taxOn($shippingCost, (string) $rate->rate, false) : 0;
        }

        return [
            'items_count' => array_sum(array_column($lines, 'quantity')),
            'subtotal' => $subtotal,
            'discount_total' => array_sum(array_column($lines, 'line_discount')),
            'coupon_discount' => $couponDiscount,
            'shipping_total' => $shippingCost,
            'shipping_tax' => $shippingTax,
            'items_tax' => $itemsTax,
            'tax_total' => $itemsTax + $shippingTax,
            'grand_total' => $subtotal - $couponDiscount + $shippingCost + $shippingTax + ($inclusive ? 0 : $itemsTax),
            'prices_include_tax' => $inclusive,
            'lines' => $lineTotals,
            'coupon' => $coupon,
            'coupon_issue' => $couponIssue,
            'shipping_enabled' => $settings['shipping_enabled'],
            'shipping_rates' => $rates,
            'shipping_method' => $method,
            'shipping_issue' => $shippingIssue,
        ];
    }

    /**
     * Shipping options as the storefront shows them.
     *
     * @param  list<ShippingRate>  $rates
     * @return list<array<string, mixed>>
     */
    public function presentRates(array $rates): array
    {
        return array_map(fn (array $rate): array => [
            'id' => $rate['method']->id,
            'type' => $rate['method']->type,
            'name' => $rate['method']->name,
            'description' => $rate['method']->description,
            'delivery_estimate' => $rate['method']->delivery_estimate,
            'cost' => Money::fromMinor($rate['cost']),
        ], $rates);
    }

    /**
     * @param  array<string, mixed>|null  $address
     * @return array{country: string, state: string|null, city: string|null}
     */
    private function location(?array $address): array
    {
        return [
            'country' => strtoupper((string) ($address['country'] ?? '')) ?: (string) config('ecommerce.default_country', 'BD'),
            'state' => isset($address['state']) ? (string) $address['state'] : null,
            'city' => isset($address['city']) ? (string) $address['city'] : null,
        ];
    }
}
