<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A shopping cart: a guest's (found by its token) or a signed-in customer's (one per user).
 * Carts store only items and quantities; prices are always calculated when the cart is read.
 */
#[Fillable(['token', 'user_id', 'coupon_code'])]
class Cart extends Model
{
    use MassPrunable;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderBy('id');
    }

    /**
     * Abandoned guest carts.
     *
     * @return Builder<Cart>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereNull('user_id')
            ->where('updated_at', '<', now()->subDays((int) config('ecommerce.cart.guest_lifetime_days', 30)));
    }
}
