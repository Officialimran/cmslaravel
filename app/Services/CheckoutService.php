<?php

namespace App\Services;

use App\Enums\AddressType;
use App\Enums\AdminPermission;
use App\Enums\CustomerActivityType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Notifications\OrderPlacedNotification;
use App\Services\Payments\PaymentInitiation;
use App\Services\Pricing\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a cart into an order.
 *
 * Everything happens in one transaction: the cart row is locked (so a double-submitted checkout
 * waits, then finds the cart empty), every line is re-validated and re-priced from the database,
 * stock is taken through InventoryService (which locks the inventory rows), and the order stores
 * snapshots of prices, discounts, costs, SKUs and variation attributes. Nothing the client sends
 * about prices, discounts, totals or stock is used.
 *
 * Coupons are re-validated and their use recorded with the coupon row locked; shipping and tax
 * are recalculated from the database (OrderTotalsService).
 *
 * @phpstan-import-type PricedLine from CartService
 * @phpstan-import-type LineTotals from OrderTotalsService
 */
class CheckoutService
{
    public function __construct(
        private readonly CartService $carts,
        private readonly InventoryService $inventory,
        private readonly CustomerService $customers,
        private readonly CouponService $coupons,
        private readonly PaymentService $payments,
        private readonly StoreSettingsService $settings,
        private readonly InvoiceService $invoices,
        private readonly StoreNotifier $notifier,
    ) {}

    /**
     * Place an order from the cart.
     *
     * @param  array<string, mixed>  $data  Validated checkout data (see Shop\CheckoutRequest).
     * @param  array{ip?: string|null, user_agent?: string|null}  $meta
     * @return array{order: Order, access_key: string|null, created: bool, payment: PaymentInitiation} access_key is set for guest orders only.
     *
     * @throws ValidationException when the cart is empty, a line can no longer be bought, the coupon or delivery option
     *                             does not apply, the payment method does not accept the total, or the total changed.
     * @throws ActionNotAllowedException when guests may not check out.
     */
    public function place(?Cart $cart, array $data, ?User $user, array $meta = []): array
    {
        $result = $this->placeOrder($cart, $data, $user, $meta);

        return [...$result, 'payment' => $this->payments->initiate($result['order'])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{ip?: string|null, user_agent?: string|null}  $meta
     * @return array{order: Order, access_key: string|null, created: bool}
     */
    private function placeOrder(?Cart $cart, array $data, ?User $user, array $meta): array
    {
        $checkoutKey = $data['checkout_key'] ?? null;

        if ($checkoutKey !== null && ($existing = $this->existingOrder($checkoutKey, $user)) !== null) {
            return ['order' => $existing, 'access_key' => $user === null ? $this->accessKey($checkoutKey) : null, 'created' => false];
        }

        if ($user === null && ! $this->settings->get('guest_checkout')) {
            throw new ActionNotAllowedException('Please sign in or create an account to check out.');
        }

        if ($cart === null) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
        }

        try {
            return $this->create($cart, $data, $user, $meta, $checkoutKey);
        } catch (UniqueConstraintViolationException $exception) {
            // The same idempotency key was submitted twice at the same moment: return the order the other request made.
            $existing = $checkoutKey !== null ? $this->existingOrder($checkoutKey, $user) : null;

            if ($existing === null) {
                throw $exception;
            }

            return ['order' => $existing, 'access_key' => $user === null ? $this->accessKey($checkoutKey) : null, 'created' => false];
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{ip?: string|null, user_agent?: string|null}  $meta
     * @return array{order: Order, access_key: string|null, created: bool}
     */
    private function create(Cart $cart, array $data, ?User $user, array $meta, ?string $checkoutKey): array
    {
        return DB::transaction(function () use ($cart, $data, $user, $meta, $checkoutKey): array {
            Cart::query()->whereKey($cart->id)->lockForUpdate()->first();

            $items = $cart->items()
                ->with(['product' => fn ($query) => $query->withTrashed(), 'variation'])
                ->get()
                ->sortBy(fn (CartItem $item): array => [$item->product_id, $item->variation_key])
                ->values();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }

            $lines = $this->priceItems($items->all());
            [$billing, $shipping] = $this->addresses($data, $user);
            $email = $data['email'] ?? $billing['email'] ?? $user?->email;
            $coupon = $this->coupon($data['coupon_code'] ?? $cart->coupon_code);

            $totals = $this->carts->totals($lines, [
                'coupon' => $coupon,
                'shipping_address' => $shipping,
                'billing_address' => $billing,
                'shipping_method_id' => isset($data['shipping_method_id']) ? (int) $data['shipping_method_id'] : null,
                'user' => $user,
                'email' => $email,
            ]);

            if ($totals['coupon_issue'] !== null) {
                throw ValidationException::withMessages(['coupon_code' => $totals['coupon_issue']]);
            }

            if ($totals['shipping_issue'] !== null) {
                throw ValidationException::withMessages(['shipping_method_id' => $totals['shipping_issue']]);
            }

            $paymentMethod = $this->paymentMethod((string) $data['payment_method'], $totals['grand_total']);

            if (isset($data['expected_total']) && Money::toMinor($data['expected_total']) !== $totals['grand_total']) {
                throw ValidationException::withMessages([
                    'expected_total' => 'Prices in your cart have changed since you last viewed it. Please review your cart and try again.',
                ]);
            }

            $accessKey = $user === null ? $this->accessKey($checkoutKey) : null;

            $order = Order::query()->create([
                'order_number' => 'TMP-'.Str::random(24),
                'user_id' => $user?->id,
                'customer_name' => trim($billing['first_name'].' '.($billing['last_name'] ?? '')),
                'customer_email' => $email,
                'customer_phone' => $billing['phone'] ?? $user?->phone,
                'billing_address' => $billing,
                'shipping_address' => $shipping,
                'status' => OrderStatus::Pending,
                'payment_method' => $paymentMethod->code,
                'payment_method_id' => $paymentMethod->id,
                'payment_status' => PaymentStatus::Pending,
                'currency' => config('ecommerce.currency'),
                'items_count' => $totals['items_count'],
                'subtotal' => Money::fromMinor($totals['subtotal']),
                'discount_total' => Money::fromMinor($totals['discount_total']),
                'coupon_code' => $totals['coupon']?->code,
                'coupon_id' => $totals['coupon']?->id,
                'coupon_discount' => Money::fromMinor($totals['coupon_discount']),
                'shipping_method_id' => $totals['shipping_method']?->id,
                'shipping_method_name' => $totals['shipping_method']?->name,
                'shipping_total' => Money::fromMinor($totals['shipping_total']),
                'shipping_tax' => Money::fromMinor($totals['shipping_tax']),
                'tax_total' => Money::fromMinor($totals['tax_total']),
                'prices_include_tax' => $totals['prices_include_tax'],
                'grand_total' => Money::fromMinor($totals['grand_total']),
                'cost_total' => Money::fromMinor($this->costTotal($lines)),
                'customer_note' => $data['customer_note'] ?? null,
                'checkout_key' => $checkoutKey,
                'access_key_hash' => $accessKey ? hash('sha256', $accessKey) : null,
                'ip_address' => $meta['ip'] ?? null,
                'user_agent' => isset($meta['user_agent']) ? Str::limit($meta['user_agent'], 250, '') : null,
                'placed_at' => now(),
            ]);

            $order->forceFill(['order_number' => sprintf('%s%06d', config('ecommerce.orders.number_prefix'), $order->id)])->save();

            foreach ($lines as $cartItemId => $line) {
                $this->createItem($order, $line, $totals['lines'][$cartItemId], $cartItemId);
            }

            if ($totals['coupon'] !== null) {
                $this->coupons->redeem($totals['coupon'], $order, $totals['coupon_discount']);
            }

            $order->statusHistory()->create(['to_status' => OrderStatus::Pending, 'user_id' => $user?->id, 'note' => 'Order placed.']);

            if ($user !== null) {
                $this->customers->log($user, CustomerActivityType::OrderPlaced, "Placed order {$order->order_number} ({$order->currency} {$order->grand_total}).", ['order_id' => $order->id], null, $meta['ip'] ?? null);

                if ($data['save_addresses'] ?? false) {
                    $this->saveAddresses($user, $data, $billing, $shipping);
                }
            }

            $cart->items()->delete();
            $cart->forceFill(['coupon_code' => null])->save();

            $this->invoices->issueAutomatically($order, 'order');
            $this->notifier->staff(AdminPermission::OrdersView, new NewOrderNotification($order));
            $this->notifier->customer($order, new OrderPlacedNotification($order));

            return ['order' => $order->load('items'), 'access_key' => $accessKey, 'created' => true];
        });
    }

    /**
     * Re-validate and price every cart line from current data.
     *
     * @param  list<CartItem>  $items
     * @return array<int, PricedLine> Keyed by cart item id.
     *
     * @throws ValidationException listing every line that cannot be bought.
     */
    private function priceItems(array $items): array
    {
        $errors = [];
        $lines = [];

        foreach ($items as $item) {
            if ($issue = $this->carts->issue($item->product, $item->variation, $item->quantity)) {
                $errors["items.{$item->id}"] = ($item->product->name ?? 'An item').': '.$issue;

                continue;
            }

            $lines[$item->id] = $this->carts->priceLine($item->product, $item->variation, $item->quantity);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    /**
     * Save the order line with its price, coupon and tax snapshot and take the stock.
     *
     * @param  PricedLine  $line
     * @param  LineTotals  $lineTotals
     */
    private function createItem(Order $order, array $line, array $lineTotals, int $cartItemId): void
    {
        ['product' => $product, 'variation' => $variation, 'quantity' => $quantity, 'price' => $price] = $line;

        $item = $order->items()->create([
            'product_id' => $product->id,
            'product_variation_id' => $variation?->id,
            'product_name' => $product->name,
            'sku' => $variation->sku ?? $product->sku,
            'variation_label' => $variation?->label(),
            'color_name' => $variation?->color_name,
            'color_code' => $variation?->color_code,
            'size' => $variation?->size,
            'image_path' => $product->featured_image_path,
            'quantity' => $quantity,
            'regular_price' => Money::fromMinor($price->baseMinor),
            'discount_type' => $price->discountMinor > 0 ? $price->discountType : null,
            'discount_value' => $price->discountMinor > 0 ? $price->discountValue : null,
            'discount_amount' => Money::fromMinor($price->discountMinor),
            'unit_price' => Money::fromMinor($price->finalMinor()),
            'cost_price' => $product->cost_price,
            'line_subtotal' => Money::fromMinor($line['line_subtotal']),
            'line_discount' => Money::fromMinor($line['line_discount']),
            'line_total' => Money::fromMinor($line['line_total']),
            'coupon_discount' => Money::fromMinor($lineTotals['coupon_discount']),
            'tax_class' => $product->tax_class,
            'tax_label' => $lineTotals['tax_label'],
            'tax_rate' => $lineTotals['tax_rate'],
            'tax_amount' => Money::fromMinor($lineTotals['tax_amount']),
        ]);

        if ($this->carts->stockOf($product, $variation) === null) {
            return;
        }

        try {
            $taken = $this->inventory->deductForSale($product, $variation, $quantity, $product->backorders->allowsBackorders(), [
                'source' => $order,
                'reason' => 'Order placed',
                'reference' => $order->order_number,
            ]);
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages(["items.{$cartItemId}" => "{$product->name}: only {$exception->available} left in stock."]);
        }

        if ($taken < $quantity) {
            $item->forceFill(['backordered_quantity' => $quantity - $taken])->save();
        }
    }

    /**
     * @throws ValidationException when the code does not exist.
     */
    private function coupon(?string $code): ?Coupon
    {
        if (blank($code)) {
            return null;
        }

        return $this->coupons->find($code) ?? throw ValidationException::withMessages(['coupon_code' => 'This coupon code is not valid.']);
    }

    /**
     * @throws ValidationException when the method is not offered or does not accept this total.
     */
    private function paymentMethod(string $code, int $grandTotal): PaymentMethod
    {
        $method = PaymentMethod::query()->active()->where('code', $code)->first();

        if ($method === null) {
            throw ValidationException::withMessages(['payment_method' => 'Choose an available payment method.']);
        }

        if (! $method->acceptsAmount(Money::fromMinor($grandTotal))) {
            throw ValidationException::withMessages(['payment_method' => "{$method->name} is not available for an order of this amount."]);
        }

        return $method;
    }

    /**
     * Billing and shipping snapshots, from a saved address of the customer or the submitted fields.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function addresses(array $data, ?User $user): array
    {
        $billing = $this->address($data, 'billing', $user);
        $shipping = ($data['ship_to_billing'] ?? true) ? Arr::except($billing, ['email']) : $this->address($data, 'shipping', $user);

        $billing['email'] ??= $data['email'] ?? $user?->email;

        return [$billing, $shipping];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function address(array $data, string $type, ?User $user): array
    {
        if ($user !== null && ! empty($data["{$type}_address_id"])) {
            return $user->addresses()->findOrFail($data["{$type}_address_id"])->toSnapshot();
        }

        return [
            ...array_fill_keys(CustomerAddress::SNAPSHOT_FIELDS, null),
            'country' => 'BD',
            ...Arr::only($data[$type] ?? [], CustomerAddress::SNAPSHOT_FIELDS),
        ];
    }

    /**
     * Keep the entered addresses on the customer's account (unless they came from it).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $billing
     * @param  array<string, mixed>  $shipping
     */
    private function saveAddresses(User $user, array $data, array $billing, array $shipping): void
    {
        if (empty($data['billing_address_id'])) {
            $this->customers->saveAddress($user, [...$billing, 'type' => AddressType::Billing->value]);
        }

        if (empty($data['shipping_address_id'])) {
            $this->customers->saveAddress($user, [...$shipping, 'type' => AddressType::Shipping->value]);
        }
    }

    /**
     * @param  array<int, PricedLine>  $lines
     */
    private function costTotal(array $lines): int
    {
        return array_sum(array_map(fn (array $line): int => Money::toMinor($line['product']->cost_price) * $line['quantity'], $lines));
    }

    /**
     * The key a guest uses to look up their order. Derived from the idempotency key when there is
     * one, so a retried checkout can hand the same key back.
     */
    private function accessKey(?string $checkoutKey): string
    {
        return $checkoutKey !== null
            ? substr(hash_hmac('sha256', "order-access|{$checkoutKey}", (string) config('app.key')), 0, 40)
            : Str::random(40);
    }

    /**
     * The order an earlier request with the same idempotency key created, when it was made by the
     * same customer (or by a guest, for a guest checkout).
     *
     * @throws ValidationException when the key belongs to someone else's order.
     */
    private function existingOrder(string $checkoutKey, ?User $user): ?Order
    {
        $order = Order::query()->where('checkout_key', $checkoutKey)->first();

        if ($order !== null && $order->user_id !== $user?->id) {
            throw ValidationException::withMessages(['checkout_key' => 'This checkout key has already been used.']);
        }

        return $order?->load('items');
    }
}
