<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A delivery area (countries, optionally narrowed to districts or cities) with its own shipping
 * methods. Zones are matched in position order; the first one containing the address wins.
 */
#[Fillable(['name', 'position', 'is_active'])]
class ShippingZone extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ShippingZoneLocation, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(ShippingZoneLocation::class)->orderBy('id');
    }

    /**
     * @return HasMany<ShippingMethod, $this>
     */
    public function methods(): HasMany
    {
        return $this->hasMany(ShippingMethod::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Whether an address in this country and region (district, state or city) is inside the zone.
     * Requires the locations relation to be loaded.
     */
    public function contains(string $country, ?string $region, ?string $city = null): bool
    {
        $candidates = array_filter(array_map(fn (?string $value): string => mb_strtolower(trim((string) $value)), [$region, $city]));

        return $this->locations->contains(fn (ShippingZoneLocation $location): bool => strtoupper($location->country) === strtoupper($country)
            && ($location->region === null || $location->region === '' || in_array(mb_strtolower(trim($location->region)), $candidates, true)));
    }
}
