<?php

namespace App\Services;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\User;
use App\Services\Pricing\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Coupon validation, discount calculation, redemption and administration.
 *
 * Stacking rules: product discounts (sale prices) apply first; a coupon then discounts what is
 * left of the eligible lines. One coupon per order. A coupon that excludes sale items does not
 * apply to lines that already have a product discount, so they are never discounted twice.
 * The discount never exceeds the coupon's maximum or the eligible amount.
 *
 * @phpstan-import-type PricedLine from CartService
 */
class CouponService
{
    public function find(?string $code): ?Coupon
    {
        $code = $this->normalize($code);

        return $code !== '' ? Coupon::query()->where('code', $code)->first() : null;
    }

    /**
     * Why the coupon cannot be used on these lines by this customer, or null when it can.
     *
     * @param  array<int|string, PricedLine>  $lines
     */
    public function issue(Coupon $coupon, array $lines, ?User $user, ?string $email): ?string
    {
        if ($coupon->state() !== 'active') {
            return match ($coupon->state()) {
                'expired' => 'This coupon has expired.',
                'scheduled' => 'This coupon is not valid yet.',
                'used_up' => 'This coupon has reached its usage limit.',
                default => 'This coupon is not valid.',
            };
        }

        $subtotal = array_sum(array_column($lines, 'line_total'));

        if ($coupon->min_order_amount !== null && $subtotal < Money::toMinor($coupon->min_order_amount)) {
            return "This coupon needs a minimum order of {$coupon->min_order_amount}.";
        }

        if ($coupon->usage_limit_per_customer !== null && $this->usesBy($coupon, $user, $email) >= $coupon->usage_limit_per_customer) {
            return 'You have already used this coupon the maximum number of times.';
        }

        if ($this->eligibleLines($coupon, $lines) === []) {
            return $coupon->exclude_sale_items
                ? 'This coupon does not apply to the items in your cart (items already on sale are excluded).'
                : 'This coupon does not apply to the items in your cart.';
        }

        return null;
    }

    /**
     * The coupon's discount on each eligible line (minor units, keyed like $lines). Lines it does
     * not apply to are left out. Free shipping coupons discount nothing here.
     *
     * @param  array<int|string, PricedLine>  $lines
     * @return array<int|string, int>
     */
    public function allocate(Coupon $coupon, array $lines): array
    {
        if ($coupon->type === CouponType::FreeShipping) {
            return [];
        }

        $eligible = [];

        foreach ($this->eligibleLines($coupon, $lines) as $key) {
            $eligible[$key] = $lines[$key]['line_total'];
        }

        $eligibleTotal = array_sum($eligible);

        if ($eligibleTotal <= 0) {
            return [];
        }

        $discount = $coupon->type === CouponType::Percentage
            ? intdiv(2 * $eligibleTotal * (int) bcmul((string) $coupon->amount, '100', 0) + 10000, 20000)
            : Money::toMinor($coupon->amount);

        if ($coupon->max_discount !== null) {
            $discount = min($discount, Money::toMinor($coupon->max_discount));
        }

        $discount = max(0, min($discount, $eligibleTotal));

        // Share the discount out in proportion to each line, then hand out the rounding remainder.
        $allocation = [];

        foreach ($eligible as $key => $amount) {
            $allocation[$key] = intdiv($discount * $amount, $eligibleTotal);
        }

        $remainder = $discount - array_sum($allocation);

        foreach (array_reverse(array_keys($eligible), true) as $key) {
            if ($remainder <= 0) {
                break;
            }

            $room = min($remainder, $eligible[$key] - $allocation[$key]);
            $allocation[$key] += $room;
            $remainder -= $room;
        }

        return array_filter($allocation);
    }

    /**
     * Record the coupon's use on a placed order. The coupon row is locked so two orders cannot
     * both take its last use.
     *
     * @throws ValidationException when the coupon ran out in the meantime.
     */
    public function redeem(Coupon $coupon, Order $order, int $discountMinor): void
    {
        /** @var Coupon $locked */
        $locked = Coupon::query()->whereKey($coupon->id)->lockForUpdate()->firstOrFail();

        if ($locked->usage_limit !== null && $locked->used_count >= $locked->usage_limit) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon has reached its usage limit.']);
        }

        if ($locked->usage_limit_per_customer !== null && $this->usesBy($locked, $order->customer()->getResults(), $order->customer_email) >= $locked->usage_limit_per_customer) {
            throw ValidationException::withMessages(['coupon_code' => 'You have already used this coupon the maximum number of times.']);
        }

        $locked->usages()->create([
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'email' => $order->customer_email !== null ? mb_strtolower($order->customer_email) : null,
            'discount' => Money::fromMinor($discountMinor),
        ]);
        $locked->increment('used_count');
    }

    /**
     * Give the use back when an order is cancelled or fails. Safe to call more than once.
     */
    public function release(Order $order): void
    {
        $usage = CouponUsage::query()->where('order_id', $order->id)->lockForUpdate()->first();

        if ($usage === null) {
            return;
        }

        Coupon::query()->whereKey($usage->coupon_id)->lockForUpdate()->first();
        $usage->delete();
        Coupon::query()->whereKey($usage->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, ?Coupon $coupon = null): Coupon
    {
        return DB::transaction(function () use ($data, $coupon): Coupon {
            $data['code'] = $this->normalize($data['code'] ?? '');

            if (($data['type'] ?? null) === CouponType::FreeShipping->value) {
                $data['amount'] = 0;
                $data['max_discount'] = null;
            }

            if (($data['type'] ?? null) === CouponType::FixedCart->value) {
                $data['max_discount'] = null;
            }

            $coupon ??= new Coupon;
            $coupon->fill(Arr::except($data, ['product_ids', 'category_ids']))->save();
            $coupon->products()->sync($data['product_ids'] ?? []);
            $coupon->categories()->sync($data['category_ids'] ?? []);

            return $coupon;
        });
    }

    public function normalize(?string $code): string
    {
        return mb_strtoupper(trim((string) $code));
    }

    /**
     * How often this customer (by account, or by email for guests) has used the coupon.
     */
    private function usesBy(Coupon $coupon, ?User $user, ?string $email): int
    {
        if ($user === null && blank($email)) {
            return 0;
        }

        return $coupon->usages()
            ->where(function ($query) use ($user, $email): void {
                if ($user !== null) {
                    $query->orWhere('user_id', $user->id);
                }

                if (filled($email)) {
                    $query->orWhere('email', mb_strtolower((string) $email));
                }
            })
            ->count();
    }

    /**
     * Keys of the lines the coupon applies to. A coupon limited to products and/or categories
     * applies to a line whose product is listed or belongs to a listed category.
     *
     * @param  array<int|string, PricedLine>  $lines
     * @return list<int|string>
     */
    private function eligibleLines(Coupon $coupon, array $lines): array
    {
        $productIds = $coupon->products()->pluck('products.id')->map(intval(...))->all();
        $categoryIds = $coupon->categories()->pluck('product_categories.id')->map(intval(...))->all();
        $inCategories = $categoryIds === [] ? [] : DB::table('product_category_product')
            ->whereIn('product_category_id', $categoryIds)
            ->whereIn('product_id', array_map(fn (array $line): int => $line['product']->id, $lines))
            ->pluck('product_id')
            ->map(intval(...))
            ->all();

        $keys = [];

        foreach ($lines as $key => $line) {
            $productId = $line['product']->id;

            $restricted = $productIds !== [] || $categoryIds !== [];

            if ($restricted && ! in_array($productId, $productIds, true) && ! in_array($productId, $inCategories, true)) {
                continue;
            }

            if ($coupon->exclude_sale_items && $line['line_discount'] > 0) {
                continue;
            }

            if ($line['line_total'] > 0) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
