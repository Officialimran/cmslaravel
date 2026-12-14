<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A placed order. Customer details, addresses and every item's price are snapshots taken at
 * checkout and are never recalculated from current product data.
 */
#[Fillable([
    'order_number', 'user_id', 'customer_name', 'customer_email', 'customer_phone', 'billing_address', 'shipping_address',
    'status', 'payment_method', 'payment_method_id', 'payment_status', 'currency', 'items_count', 'subtotal', 'discount_total',
    'coupon_code', 'coupon_id', 'coupon_discount', 'shipping_method_id', 'shipping_method_name', 'shipping_total', 'shipping_tax',
    'tax_total', 'prices_include_tax', 'grand_total', 'amount_paid', 'amount_refunded', 'cost_total', 'customer_note', 'checkout_key',
    'access_key_hash', 'ip_address', 'user_agent', 'placed_at',
])]
#[Hidden(['access_key_hash', 'checkout_key'])]
class Order extends Model
{
    /**
     * Query parameters understood by the filter scope.
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'status', 'payment_status', 'payment_method', 'user_id', 'customer', 'from', 'to'];

    /**
     * Columns a list may be sorted by (query value => column).
     *
     * @var array<string, string>
     */
    public const SORTABLE = [
        'placed_at' => 'placed_at',
        'grand_total' => 'grand_total',
        'order_number' => 'id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'billing_address' => 'array',
            'shipping_address' => 'array',
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'items_count' => 'integer',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'coupon_discount' => 'decimal:2',
            'shipping_total' => 'decimal:2',
            'shipping_tax' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'prices_include_tax' => 'boolean',
            'grand_total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'amount_refunded' => 'decimal:2',
            'cost_total' => 'decimal:2',
            'stock_released_at' => 'datetime',
            'placed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<OrderNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(OrderNote::class)->latest('id');
    }

    /**
     * @return MorphMany<StockMovement, $this>
     */
    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'source')->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<Shipment, $this>
     */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * @return BelongsTo<ShippingMethod, $this>
     */
    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /**
     * Invoices and credit notes, oldest first.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('id');
    }

    /**
     * @return HasMany<ReturnRequest, $this>
     */
    public function returnRequests(): HasMany
    {
        return $this->hasMany(ReturnRequest::class)->latest('id');
    }

    /**
     * @return HasOne<CouponUsage, $this>
     */
    public function couponUsage(): HasOne
    {
        return $this->hasOne(CouponUsage::class);
    }

    /**
     * What is still owed: the grand total minus what has been paid (refunds are not counted, as
     * refunded money is no longer owed by the customer).
     */
    public function balanceDue(): string
    {
        $due = bcsub((string) $this->grand_total, (string) $this->amount_paid, 2);

        return bccomp($due, '0', 2) > 0 ? $due : '0.00';
    }

    /**
     * Money received and not yet paid back.
     */
    public function refundableAmount(): string
    {
        $refundable = bcsub((string) $this->amount_paid, (string) $this->amount_refunded, 2);

        return bccomp($refundable, '0', 2) > 0 ? $refundable : '0.00';
    }

    public function isGuest(): bool
    {
        return $this->user_id === null;
    }

    /**
     * Whether the key a guest received at checkout opens this order.
     */
    public function acceptsAccessKey(?string $key): bool
    {
        return $this->access_key_hash !== null && is_string($key) && $key !== '' && hash_equals($this->access_key_hash, hash('sha256', $key));
    }

    /**
     * Whether the customer may still cancel the order themselves.
     */
    public function isCancellableByCustomer(): bool
    {
        return in_array($this->status->value, config('ecommerce.orders.customer_cancellable_statuses', []), true);
    }

    /**
     * Gross profit at the prices and costs recorded when the order was placed (before tax and shipping).
     */
    public function grossProfit(): string
    {
        return number_format((float) $this->subtotal - (float) $this->coupon_discount - (float) $this->cost_total, 2, '.', '');
    }

    /**
     * @param  Builder<Order>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('order_number', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")
                ->orWhere('customer_email', 'like', "%{$search}%")
                ->orWhere('customer_phone', 'like', "%{$search}%")))
            ->when(OrderStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, OrderStatus $status) => $query->where('status', $status))
            ->when(PaymentStatus::tryFrom((string) ($filters['payment_status'] ?? '')), fn (Builder $query, PaymentStatus $status) => $query->where('payment_status', $status))
            ->when(trim((string) ($filters['payment_method'] ?? '')), fn (Builder $query, string $method) => $query->where('payment_method', $method))
            ->when((int) ($filters['user_id'] ?? 0), fn (Builder $query, int $id) => $query->where('user_id', $id))
            ->when(($filters['customer'] ?? null) === 'guest', fn (Builder $query) => $query->whereNull('user_id'))
            ->when(($filters['customer'] ?? null) === 'registered', fn (Builder $query) => $query->whereNotNull('user_id'))
            ->when($this->date($filters['from'] ?? null), fn (Builder $query, Carbon $from) => $query->where('placed_at', '>=', $from->startOfDay()))
            ->when($this->date($filters['to'] ?? null), fn (Builder $query, Carbon $to) => $query->where('placed_at', '<=', $to->endOfDay()));
    }

    /**
     * Order by a whitelisted column: "placed_at" ascending, "-placed_at" descending.
     *
     * @param  Builder<Order>  $query
     */
    #[Scope]
    protected function sorted(Builder $query, mixed $sort, string $default = '-placed_at'): void
    {
        $sort = is_string($sort) && isset(self::SORTABLE[ltrim($sort, '-')]) ? $sort : $default;

        $query->orderBy(self::SORTABLE[ltrim($sort, '-')], str_starts_with($sort, '-') ? 'desc' : 'asc')->orderByDesc('id');
    }

    /**
     * Orders that count towards sales and customer spending (not cancelled, refunded or failed).
     *
     * @param  Builder<Order>  $query
     */
    #[Scope]
    protected function counted(Builder $query): void
    {
        $query->whereIn('status', OrderStatus::counted());
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
