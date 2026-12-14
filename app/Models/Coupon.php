<?php

namespace App\Models;

use App\Enums\CouponType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A discount code. Percentage and fixed coupons discount the eligible items (after any product
 * discount); free shipping coupons unlock free shipping methods that require a coupon.
 * Codes are stored upper-case and matched case-insensitively.
 */
#[Fillable([
    'code', 'description', 'type', 'amount', 'max_discount', 'min_order_amount', 'exclude_sale_items',
    'usage_limit', 'usage_limit_per_customer', 'starts_at', 'expires_at', 'is_active',
])]
class Coupon extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'amount' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'exclude_sale_items' => 'boolean',
            'usage_limit' => 'integer',
            'usage_limit_per_customer' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Products the coupon is limited to (none means every product).
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    /**
     * Categories the coupon is limited to (none means every category).
     *
     * @return BelongsToMany<ProductCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ProductCategory::class, 'coupon_product_category');
    }

    /**
     * @return HasMany<CouponUsage, $this>
     */
    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    /**
     * "active", "scheduled", "expired", "used_up" or "inactive".
     */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            $this->expires_at !== null && $this->expires_at->isPast() => 'expired',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'scheduled',
            $this->usage_limit !== null && $this->used_count >= $this->usage_limit => 'used_up',
            default => 'active',
        };
    }

    /**
     * @param  Builder<Coupon>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('code', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")))
            ->when(CouponType::tryFrom((string) ($filters['type'] ?? '')), fn (Builder $query, CouponType $type) => $query->where('type', $type))
            ->when($filters['state'] ?? null, function (Builder $query, string $state): void {
                match ($state) {
                    'inactive' => $query->where('is_active', false),
                    'expired' => $query->where('is_active', true)->where('expires_at', '<', now()),
                    'scheduled' => $query->where('is_active', true)->where('starts_at', '>', now()),
                    'active' => $query->where('is_active', true)
                        ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
                        ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now())),
                    default => null,
                };
            });
    }
}
