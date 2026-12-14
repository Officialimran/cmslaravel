<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A group of products that cost more (or less) to ship, such as bulky items. Shipping methods
 * may add a per-unit cost for each class.
 */
#[Fillable(['name', 'slug', 'description'])]
class ShippingClass extends Model
{
    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
