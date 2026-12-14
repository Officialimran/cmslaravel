<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tax percentage of a tax class for a place: everywhere (no country), a country, or one region
 * (state, district or city) of a country. The most specific active rate for an address applies.
 */
#[Fillable(['tax_class_id', 'name', 'country', 'region', 'rate', 'applies_to_shipping', 'is_active'])]
class TaxRate extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'applies_to_shipping' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<TaxClass, $this>
     */
    public function taxClass(): BelongsTo
    {
        return $this->belongsTo(TaxClass::class);
    }

    /**
     * How specific the rate is for a location: 2 region, 1 country, 0 everywhere, null no match.
     */
    public function specificityFor(string $country, ?string $region, ?string $city = null): ?int
    {
        if ($this->country === null || $this->country === '') {
            return 0;
        }

        if (strtoupper($this->country) !== strtoupper($country)) {
            return null;
        }

        if ($this->region === null || $this->region === '') {
            return 1;
        }

        $candidates = array_filter(array_map(fn (?string $value): string => mb_strtolower(trim((string) $value)), [$region, $city]));

        return in_array(mb_strtolower(trim($this->region)), $candidates, true) ? 2 : null;
    }
}
