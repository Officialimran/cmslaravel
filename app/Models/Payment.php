<?php

namespace App\Models;

use App\Enums\PaymentTransactionStatus;
use App\Enums\PaymentTransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * One payment transaction of an order: money received (type payment) or paid back (type refund).
 * Amounts are always positive; the type says which way the money moved. Only completed
 * transactions count towards the order's paid and refunded amounts.
 */
#[Fillable([
    'order_id', 'payment_method_id', 'method_name', 'gateway', 'type', 'status', 'amount', 'currency', 'transaction_id',
    'refunded_payment_id', 'gateway_response', 'note', 'admin_id', 'processed_at',
])]
class Payment extends Model
{
    /**
     * Query parameters understood by the filter scope.
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'type', 'status', 'payment_method_id', 'from', 'to'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => PaymentTransactionType::class,
            'status' => PaymentTransactionStatus::class,
            'amount' => 'decimal:2',
            'gateway_response' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function refundedPayment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'refunded_payment_id');
    }

    /**
     * @param  Builder<Payment>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('transaction_id', 'like', "%{$search}%")
                ->orWhereHas('order', fn (Builder $query) => $query
                    ->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%"))))
            ->when(PaymentTransactionType::tryFrom((string) ($filters['type'] ?? '')), fn (Builder $query, PaymentTransactionType $type) => $query->where('type', $type))
            ->when(PaymentTransactionStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, PaymentTransactionStatus $status) => $query->where('status', $status))
            ->when((int) ($filters['payment_method_id'] ?? 0), fn (Builder $query, int $id) => $query->where('payment_method_id', $id))
            ->when($this->date($filters['from'] ?? null), fn (Builder $query, Carbon $from) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($this->date($filters['to'] ?? null), fn (Builder $query, Carbon $to) => $query->where('created_at', '<=', $to->endOfDay()));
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
