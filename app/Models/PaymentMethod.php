<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A way to pay offered at checkout (cash on delivery, bank transfer, an online gateway, …).
 * The gateway key selects the driver that handles it; settings hold the driver's credentials
 * and are stored encrypted.
 */
#[Fillable([
    'code', 'name', 'description', 'instructions', 'gateway', 'settings', 'customer_reference', 'collect_on_delivery',
    'min_order_amount', 'max_order_amount', 'is_active', 'position',
])]
#[Hidden(['settings'])]
class PaymentMethod extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => 'encrypted:array',
            'customer_reference' => 'boolean',
            'collect_on_delivery' => 'boolean',
            'min_order_amount' => 'decimal:2',
            'max_order_amount' => 'decimal:2',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Whether an order of this total (decimal string) may be paid with this method.
     */
    public function acceptsAmount(string $total): bool
    {
        return ($this->min_order_amount === null || bccomp($total, $this->min_order_amount, 2) >= 0)
            && ($this->max_order_amount === null || bccomp($total, $this->max_order_amount, 2) <= 0);
    }

    /**
     * @param  Builder<PaymentMethod>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<PaymentMethod>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
