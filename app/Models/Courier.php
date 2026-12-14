<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A delivery company that carries shipments.
 */
#[Fillable(['name', 'code', 'phone', 'website', 'tracking_url', 'is_active'])]
class Courier extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Shipment, $this>
     */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /**
     * The courier's tracking page for a tracking number, when the courier has one.
     */
    public function trackingUrlFor(?string $trackingNumber): ?string
    {
        if ($this->tracking_url === null || $this->tracking_url === '' || $trackingNumber === null || $trackingNumber === '') {
            return null;
        }

        return str_replace('{tracking}', rawurlencode($trackingNumber), $this->tracking_url);
    }

    /**
     * @param  Builder<Courier>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
