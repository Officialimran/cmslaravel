<?php

namespace App\Models;

use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A customer's request to return items of an order and/or get money back.
 *
 * items_total is what the returned items were paid for (worked out by the server from the order's
 * snapshots); refund_amount is what was actually refunded when the return was completed.
 */
#[Fillable([
    'return_number', 'order_id', 'user_id', 'type', 'status', 'reason', 'customer_note', 'admin_note', 'currency',
    'items_total', 'refund_amount', 'restocked_quantity', 'payment_id', 'admin_id', 'approved_at', 'received_at',
    'completed_at', 'closed_at',
])]
class ReturnRequest extends Model
{
    /**
     * Query parameters understood by the filter scope.
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'status', 'reason', 'type', 'from', 'to'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => ReturnType::class,
            'status' => ReturnStatus::class,
            'reason' => ReturnReason::class,
            'items_total' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'restocked_quantity' => 'integer',
            'approved_at' => 'datetime',
            'received_at' => 'datetime',
            'completed_at' => 'datetime',
            'closed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /**
     * @return HasMany<ReturnRequestItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReturnRequestItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<ReturnRequestEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ReturnRequestEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function creditNote(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class)->withTrashed();
    }

    /**
     * @param  Builder<ReturnRequest>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('return_number', 'like', "%{$search}%")
                ->orWhereHas('order', fn (Builder $query) => $query
                    ->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%"))))
            ->when(ReturnStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, ReturnStatus $status) => $query->where('status', $status))
            ->when(ReturnReason::tryFrom((string) ($filters['reason'] ?? '')), fn (Builder $query, ReturnReason $reason) => $query->where('reason', $reason))
            ->when(ReturnType::tryFrom((string) ($filters['type'] ?? '')), fn (Builder $query, ReturnType $type) => $query->where('type', $type))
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
