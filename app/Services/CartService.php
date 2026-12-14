<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\User;
use App\Services\Pricing\Money;
use App\Services\Pricing\PriceBreakdown;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Shopping carts for guests (found by token) and signed-in customers (one cart per user).
 *
 * A cart stores only items and quantities. Every time it is read, each line is re-priced with
 * the PricingService and checked against current stock, so the customer always sees what
 * checkout will charge. Checkout repeats the same checks inside its transaction.
 *
 * A cart may hold one coupon code. It is re-checked on every read; a coupon that stopped
 * applying is reported (coupon.issue) and left out of the totals.
 *
 * @phpstan-type PricedLine array{product: Product, variation: ProductVariation|null, quantity: int, price: PriceBreakdown, line_subtotal: int, line_discount: int, line_total: int}
 *
 * @phpstan-import-type Totals from OrderTotalsService
 * @phpstan-import-type TotalsContext from OrderTotalsService
 */
class CartService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly OrderTotalsService $totals,
        private readonly CouponService $coupons,
        private readonly PaymentService $payments,
    ) {}

    /**
     * The cart for this request. A signed-in customer gets their own cart, with any guest cart
     * from the same browser (its token) merged in.
     */
    public function find(?string $token, ?User $user): ?Cart
    {
        $guestCart = $this->isToken($token)
            ? Cart::query()->where('token', $token)->whereNull('user_id')->first()
            : null;

        if ($user === null) {
            return $guestCart;
        }

        $userCart = Cart::query()->where('user_id', $user->id)->first();

        if ($guestCart === null) {
            return $userCart;
        }

        if ($userCart === null) {
            $guestCart->forceFill(['user_id' => $user->id])->save();

            return $guestCart;
        }

        $this->merge($guestCart, $userCart);

        return $userCart;
    }

    public function findOrCreate(?string $token, ?User $user): Cart
    {
        return $this->find($token, $user)
            ?? Cart::query()->create(['token' => (string) Str::uuid(), 'user_id' => $user?->id]);
    }

    /**
     * Add a quantity of an item (added to the existing line for the same item).
     *
     * @throws ValidationException when the item cannot be bought in that quantity.
     */
    public function add(Cart $cart, Product $product, ?ProductVariation $variation, int $quantity): CartItem
    {
        return DB::transaction(function () use ($cart, $product, $variation, $quantity): CartItem {
            $line = $cart->items()
                ->where('product_id', $product->id)
                ->where('variation_key', $variation->id ?? 0)
                ->lockForUpdate()
                ->first();

            if ($line === null && $cart->items()->count() >= (int) config('ecommerce.cart.max_lines')) {
                throw ValidationException::withMessages(['product_id' => 'Your cart is full. Remove an item to add another.']);
            }

            $total = ($line->quantity ?? 0) + $quantity;
            $this->assertQuantity($product, $variation, $total);

            $line ??= new CartItem(['cart_id' => $cart->id, 'product_id' => $product->id, 'product_variation_id' => $variation?->id]);
            $line->quantity = $total;
            $line->save();
            $cart->touch();

            return $line;
        });
    }

    /**
     * @throws ValidationException when the item cannot be bought in that quantity.
     */
    public function update(Cart $cart, CartItem $line, int $quantity): CartItem
    {
        $line->loadMissing(['product' => fn ($query) => $query->withTrashed(), 'variation']);
        $this->assertQuantity($line->product, $line->variation, $quantity);

        $line->update(['quantity' => $quantity]);
        $cart->touch();

        return $line;
    }

    public function remove(Cart $cart, CartItem $line): void
    {
        $line->delete();
        $cart->touch();
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
        $cart->touch();
    }

    /**
     * Why an item cannot be bought in this quantity right now, or null when it can.
     */
    public function issue(?Product $product, ?ProductVariation $variation, int $quantity): ?string
    {
        if ($product === null || $product->trashed() || $product->status !== ProductStatus::Active) {
            return 'This product is no longer available.';
        }

        if ($product->isVariable() && $variation === null) {
            return 'Choose a color and size.';
        }

        if ($product->isVariable() && $variation->product_id !== $product->id) {
            return 'This option is no longer available.';
        }

        if (! $product->isVariable() && $variation !== null) {
            return 'This product has no options.';
        }

        if ($this->pricing->forPurchasable($product, $variation)->baseMinor <= 0) {
            return 'This product is not available for sale.';
        }

        $stock = $this->stockOf($product, $variation);

        if ($stock === null) {
            return $product->stock_status === StockStatus::OutOfStock ? 'Out of stock.' : null;
        }

        if ($product->backorders->allowsBackorders() || $quantity <= $stock) {
            return null;
        }

        return $stock <= 0 ? 'Out of stock.' : "Only {$stock} left in stock.";
    }

    /**
     * Units in stock across all warehouses, or null when the item does not track stock.
     */
    public function stockOf(Product $product, ?ProductVariation $variation): ?int
    {
        if ($product->isVariable()) {
            return $variation?->quantity ?? 0;
        }

        return $product->manage_stock ? (int) $product->stock_quantity : null;
    }

    /**
     * Price one line from current product data (integer minor units).
     *
     * @return PricedLine
     */
    public function priceLine(Product $product, ?ProductVariation $variation, int $quantity): array
    {
        $price = $this->pricing->forPurchasable($product, $variation);

        return [
            'product' => $product,
            'variation' => $variation,
            'quantity' => $quantity,
            'price' => $price,
            'line_subtotal' => $price->baseMinor * $quantity,
            'line_discount' => $price->discountMinor * $quantity,
            'line_total' => $price->finalMinor() * $quantity,
        ];
    }

    /**
     * Every total for priced lines: coupon, shipping and tax included (see OrderTotalsService).
     *
     * @param  array<int|string, PricedLine>  $lines
     * @param  TotalsContext  $context
     * @return Totals
     */
    public function totals(array $lines, array $context = []): array
    {
        return $this->totals->calculate($lines, $context);
    }

    /**
     * Put a coupon on the cart.
     *
     * @throws ValidationException when the code is unknown or does not apply to the cart.
     */
    public function applyCoupon(Cart $cart, string $code, ?User $user, ?string $email = null): void
    {
        $coupon = $this->coupons->find($code);

        if ($coupon === null) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon code is not valid.']);
        }

        $issue = $this->coupons->issue($coupon, $this->pricedLines($cart), $user, $email ?? $user?->email);

        if ($issue !== null) {
            throw ValidationException::withMessages(['coupon_code' => $issue]);
        }

        $cart->update(['coupon_code' => $coupon->code]);
    }

    public function removeCoupon(Cart $cart): void
    {
        $cart->update(['coupon_code' => null]);
    }

    /**
     * The cart's lines that can be bought right now, priced, keyed by cart item id.
     *
     * @return array<int, PricedLine>
     */
    public function pricedLines(Cart $cart): array
    {
        $lines = [];

        foreach ($this->loadItems($cart) as $item) {
            if ($this->issue($item->product, $item->variation, $item->quantity) === null) {
                $lines[$item->id] = $this->priceLine($item->product, $item->variation, $item->quantity);
            }
        }

        return $lines;
    }

    /**
     * The cart as the storefront shows it: current prices, stock problems per line, the coupon,
     * delivery options and totals. $estimate may give a delivery location (country, state, city)
     * and a shipping_method_id to estimate shipping and tax before checkout.
     *
     * @param  array{country?: string|null, state?: string|null, city?: string|null, shipping_method_id?: int|null}  $estimate
     * @return array<string, mixed>
     */
    public function summarize(?Cart $cart, array $estimate = [], ?User $user = null): array
    {
        $items = $cart !== null ? $this->loadItems($cart) : collect();

        $lines = [];
        $priced = [];

        foreach ($items as $item) {
            $issue = $this->issue($item->product, $item->variation, $item->quantity);
            $product = $item->product;
            $priceable = $product !== null && ($product->isVariable() ? $item->variation !== null : $item->variation === null);
            $line = $priceable ? $this->priceLine($product, $item->variation, $item->quantity) : null;

            if ($line !== null && $issue === null) {
                $priced[$item->id] = $line;
            }

            $stock = $product ? $this->stockOf($product, $item->variation) : 0;

            $lines[] = [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_variation_id' => $item->product_variation_id,
                'name' => $product->name ?? 'Unavailable product',
                'slug' => $product?->slug,
                'sku' => $item->variation->sku ?? $product?->sku,
                'variation' => $item->variation ? [
                    'color_name' => $item->variation->color_name,
                    'color_code' => $item->variation->color_code,
                    'size' => $item->variation->size,
                ] : null,
                'image_url' => $product?->featured_image_url,
                'quantity' => $item->quantity,
                'unit_price' => $line ? $line['price']->toArray() : null,
                'line_subtotal' => $line ? Money::fromMinor($line['line_subtotal']) : null,
                'line_discount' => $line ? Money::fromMinor($line['line_discount']) : null,
                'line_total' => $line ? Money::fromMinor($line['line_total']) : null,
                'stock_quantity' => $stock,
                'backorder' => $product !== null && $stock !== null && $item->quantity > $stock && $product->backorders->allowsBackorders(),
                'issue' => $issue,
            ];
        }

        $coupon = $cart?->coupon_code !== null ? $this->coupons->find($cart->coupon_code) : null;
        $totals = $this->totals($priced, [
            'coupon' => $coupon,
            'shipping_address' => array_intersect_key($estimate, array_flip(['country', 'state', 'city'])),
            'shipping_method_id' => $estimate['shipping_method_id'] ?? null,
            'user' => $user,
            'email' => $user?->email,
        ]);

        foreach ($lines as &$line) {
            $line['coupon_discount'] = isset($totals['lines'][$line['id']]) ? Money::fromMinor($totals['lines'][$line['id']]['coupon_discount']) : null;
        }

        unset($line);

        return [
            'token' => $cart?->token,
            'currency' => config('ecommerce.currency'),
            'items' => $lines,
            'items_count' => $totals['items_count'],
            'subtotal' => Money::fromMinor($totals['subtotal']),
            'discount_total' => Money::fromMinor($totals['discount_total']),
            'coupon' => $cart?->coupon_code !== null ? [
                'code' => $cart->coupon_code,
                'type' => $coupon?->type,
                'description' => $coupon?->description,
                'discount' => Money::fromMinor($totals['coupon_discount']),
                'issue' => $coupon === null ? 'This coupon code is not valid.' : $totals['coupon_issue'],
            ] : null,
            'coupon_discount' => Money::fromMinor($totals['coupon_discount']),
            'shipping_total' => Money::fromMinor($totals['shipping_total']),
            'shipping_tax' => Money::fromMinor($totals['shipping_tax']),
            'tax_total' => Money::fromMinor($totals['tax_total']),
            'prices_include_tax' => $totals['prices_include_tax'],
            'grand_total' => Money::fromMinor($totals['grand_total']),
            'shipping_required' => $totals['shipping_enabled'],
            'shipping_methods' => $this->totals->presentRates($totals['shipping_rates']),
            'shipping_method_id' => $totals['shipping_method']?->id,
            'shipping_issue' => $priced !== [] ? $totals['shipping_issue'] : null,
            'has_issues' => collect($lines)->contains(fn (array $line): bool => $line['issue'] !== null),
            'can_checkout' => $lines !== [] && collect($lines)->every(fn (array $line): bool => $line['issue'] === null),
            'payment_methods' => $this->payments->availableMethods(Money::fromMinor($totals['grand_total']))
                ->map(fn ($method): array => [
                    'key' => $method->code,
                    'label' => $method->name,
                    'description' => $method->description,
                ])
                ->values(),
        ];
    }

    /**
     * Move a guest cart's items into the customer's cart, then delete the guest cart.
     */
    private function merge(Cart $from, Cart $into): void
    {
        DB::transaction(function () use ($from, $into): void {
            $max = (int) config('ecommerce.cart.max_quantity_per_line');

            foreach ($from->items as $item) {
                $line = $into->items()->where('product_id', $item->product_id)->where('variation_key', $item->variation_key)->first();

                if ($line !== null) {
                    $line->update(['quantity' => min($max, $line->quantity + $item->quantity)]);
                } elseif ($into->items()->count() < (int) config('ecommerce.cart.max_lines')) {
                    $into->items()->create($item->only(['product_id', 'product_variation_id', 'quantity']));
                }
            }

            $from->delete();
            $into->touch();
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertQuantity(?Product $product, ?ProductVariation $variation, int $quantity): void
    {
        $max = (int) config('ecommerce.cart.max_quantity_per_line');

        if ($quantity > $max) {
            throw ValidationException::withMessages(['quantity' => "You can buy at most {$max} of one item per order."]);
        }

        if ($issue = $this->issue($product, $variation, $quantity)) {
            throw ValidationException::withMessages(['quantity' => $issue]);
        }
    }

    /**
     * @return Collection<int, CartItem>
     */
    private function loadItems(Cart $cart): Collection
    {
        return $cart->items()->with([
            'product' => fn ($query) => $query->withTrashed(),
            'variation',
        ])->get();
    }

    private function isToken(?string $token): bool
    {
        return is_string($token) && Str::isUuid($token);
    }
}
