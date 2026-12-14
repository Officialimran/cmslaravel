<?php

namespace App\Models;

use App\Enums\FreeShippingRequirement;
use App\Enums\ShippingMethodType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A delivery option of a shipping zone: a flat rate (base cost plus optional per-unit costs per
 * shipping class), free shipping (optionally requiring a minimum amount or a coupon) or local pickup.
 * Costs are entered without tax.
 */
#[Fillable([
    'shipping_zone_id', 'type', 'name', 'description', 'delivery_estimate', 'cost', 'class_costs',
    'free_shipping_requirement', 'min_amount', 'is_taxable', 'is_active', 'position',
])]
class ShippingMethod extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => ShippingMethodType::class,
            'cost' => 'decimal:2',
            'class_costs' => 'array',
            'free_shipping_requirement' => FreeShippingRequirement::class,
            'min_amount' => 'decimal:2',
            'is_taxable' => 'boolean',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ShippingZone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }
}
