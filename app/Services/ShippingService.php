<?php

namespace App\Services;

use App\Enums\FreeShippingRequirement;
use App\Enums\ShippingMethodType;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Services\Pricing\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Shipping zones, their methods and shipping cost calculation.
 *
 * The first active zone (by position) that contains the delivery address supplies the methods.
 * Flat rates charge their cost plus a per-unit cost for each product's shipping class; free
 * shipping may need a minimum amount (after the coupon) or a free shipping coupon; local pickup
 * charges its cost, usually nothing. Costs are without tax.
 *
 * @phpstan-import-type PricedLine from CartService
 *
 * @phpstan-type ShippingRate array{method: ShippingMethod, cost: int}
 */
class ShippingService
{
    /**
     * Active zones with locations and active methods, loaded once per request.
     *
     * @var Collection<int, ShippingZone>|null
     */
    private ?Collection $zones = null;

    /**
     * @param  array{country?: string|null, state?: string|null, city?: string|null}  $address
     */
    public function zoneFor(array $address): ?ShippingZone
    {
        $country = strtoupper((string) ($address['country'] ?? '')) ?: (string) config('ecommerce.default_country', 'BD');

        return $this->activeZones()->first(fn (ShippingZone $zone): bool => $zone->contains($country, $address['state'] ?? null, $address['city'] ?? null));
    }

    /**
     * Methods available for these lines at this address, with their cost (minor units).
     *
     * @param  array<int|string, PricedLine>  $lines
     * @param  array{country?: string|null, state?: string|null, city?: string|null}  $address
     * @param  int  $amountMinor  Items total after the coupon, for free shipping minimums.
     * @return list<ShippingRate>
     */
    public function ratesFor(array $lines, array $address, int $amountMinor, bool $hasFreeShippingCoupon): array
    {
        $zone = $this->zoneFor($address);

        if ($zone === null) {
            return [];
        }

        $rates = [];

        foreach ($zone->methods as $method) {
            if (! $method->is_active) {
                continue;
            }

            if ($method->type === ShippingMethodType::FreeShipping && ! $this->qualifiesForFree($method, $amountMinor, $hasFreeShippingCoupon)) {
                continue;
            }

            $rates[] = ['method' => $method, 'cost' => $this->cost($method, $lines)];
        }

        return $rates;
    }

    /**
     * @param  array<int|string, PricedLine>  $lines
     */
    public function cost(ShippingMethod $method, array $lines): int
    {
        return match ($method->type) {
            ShippingMethodType::FreeShipping => 0,
            ShippingMethodType::LocalPickup => Money::toMinor($method->cost),
            ShippingMethodType::FlatRate => Money::toMinor($method->cost) + $this->classCosts($method, $lines),
        };
    }

    /**
     * @return Collection<int, ShippingZone>
     */
    public function zones(): Collection
    {
        return ShippingZone::query()->with(['locations', 'methods'])->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Save a zone with its locations and methods (methods missing from $data are removed).
     *
     * @param  array<string, mixed>  $data
     */
    public function saveZone(array $data, ?ShippingZone $zone = null): ShippingZone
    {
        return DB::transaction(function () use ($data, $zone): ShippingZone {
            $zone ??= new ShippingZone(['position' => (int) ShippingZone::query()->max('position') + 1]);
            $zone->fill(['name' => $data['name'], 'is_active' => (bool) ($data['is_active'] ?? true)]);

            if (isset($data['position'])) {
                $zone->position = (int) $data['position'];
            }

            $zone->save();

            $zone->locations()->delete();

            foreach ($data['locations'] ?? [] as $location) {
                $zone->locations()->create([
                    'country' => strtoupper((string) $location['country']),
                    'region' => filled($location['region'] ?? null) ? trim((string) $location['region']) : null,
                ]);
            }

            $keep = [];

            foreach (array_values($data['methods'] ?? []) as $position => $methodData) {
                $method = ! empty($methodData['id']) ? $zone->methods()->whereKey($methodData['id'])->first() : null;
                $method ??= new ShippingMethod(['shipping_zone_id' => $zone->id]);
                $method->fill($this->methodAttributes($methodData) + ['position' => $position + 1])->save();
                $keep[] = $method->id;
            }

            $zone->methods()->whereNotIn('id', $keep)->delete();

            return $zone->load(['locations', 'methods']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function methodAttributes(array $data): array
    {
        $type = ShippingMethodType::from($data['type']);
        $requirement = $type === ShippingMethodType::FreeShipping
            ? FreeShippingRequirement::tryFrom((string) ($data['free_shipping_requirement'] ?? '')) ?? FreeShippingRequirement::None
            : null;
        $needsMinimum = in_array($requirement, [FreeShippingRequirement::MinAmount, FreeShippingRequirement::MinAmountOrCoupon], true);

        return [
            'type' => $type,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'delivery_estimate' => $data['delivery_estimate'] ?? null,
            'cost' => $type === ShippingMethodType::FreeShipping ? 0 : ($data['cost'] ?? 0),
            'class_costs' => $type === ShippingMethodType::FlatRate
                ? collect($data['class_costs'] ?? [])->filter(fn (mixed $cost): bool => is_numeric($cost) && (float) $cost > 0)->map(fn (mixed $cost): string => Money::fromMinor(Money::toMinor((string) $cost)))->all() ?: null
                : null,
            'free_shipping_requirement' => $requirement,
            'min_amount' => $needsMinimum ? $data['min_amount'] : null,
            'is_taxable' => $type !== ShippingMethodType::FreeShipping && (bool) ($data['is_taxable'] ?? true),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    private function qualifiesForFree(ShippingMethod $method, int $amountMinor, bool $hasFreeShippingCoupon): bool
    {
        $meetsMinimum = $method->min_amount === null || $amountMinor >= Money::toMinor($method->min_amount);

        return match ($method->free_shipping_requirement ?? FreeShippingRequirement::None) {
            FreeShippingRequirement::None => true,
            FreeShippingRequirement::MinAmount => $meetsMinimum,
            FreeShippingRequirement::Coupon => $hasFreeShippingCoupon,
            FreeShippingRequirement::MinAmountOrCoupon => $meetsMinimum || $hasFreeShippingCoupon,
        };
    }

    /**
     * Per-unit extra cost of the lines' shipping classes.
     *
     * @param  array<int|string, PricedLine>  $lines
     */
    private function classCosts(ShippingMethod $method, array $lines): int
    {
        $costs = $method->class_costs ?? [];

        if ($costs === []) {
            return 0;
        }

        $total = 0;

        foreach ($lines as $line) {
            $classId = $line['product']->shipping_class_id;

            if ($classId !== null && isset($costs[(string) $classId])) {
                $total += Money::toMinor((string) $costs[(string) $classId]) * $line['quantity'];
            }
        }

        return $total;
    }

    /**
     * @return Collection<int, ShippingZone>
     */
    private function activeZones(): Collection
    {
        return $this->zones ??= ShippingZone::query()
            ->where('is_active', true)
            ->with(['locations', 'methods'])
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }
}
