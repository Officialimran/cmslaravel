<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A country, or one region (district, state or city) of a country, covered by a shipping zone.
 */
#[Fillable(['shipping_zone_id', 'country', 'region'])]
class ShippingZoneLocation extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<ShippingZone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }
}
