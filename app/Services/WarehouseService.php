<?php

namespace App\Services;

use App\Exceptions\ActionNotAllowedException;
use App\Models\Warehouse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Warehouse rules.
 *
 * - Exactly one warehouse is the default (it receives stock entered on the product form);
 *   marking another as default moves the flag. The default warehouse must stay active.
 * - A warehouse that still holds stock cannot be deleted or deactivated: move its stock out first.
 *   Deleting is a soft delete, so the movement history keeps pointing at it.
 */
class WarehouseService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Warehouse
    {
        return DB::transaction(function () use ($data): Warehouse {
            $warehouse = Warehouse::query()->create($this->attributes($data));

            if ($warehouse->is_default || ! Warehouse::query()->whereKeyNot($warehouse->id)->where('is_default', true)->exists()) {
                $this->makeDefault($warehouse);
            }

            return $warehouse;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Warehouse $warehouse, array $data): Warehouse
    {
        $attributes = $this->attributes($data);

        if ($warehouse->is_default && empty($attributes['is_default'])) {
            throw new ActionNotAllowedException('Make another warehouse the default instead of unsetting it here.');
        }

        if ((int) $attributes['status'] === 0 && ($warehouse->is_default || ! empty($attributes['is_default']))) {
            throw new ActionNotAllowedException('The default warehouse must stay active.');
        }

        if ((int) $attributes['status'] === 0 && $warehouse->isActive() && $this->unitsIn($warehouse) > 0) {
            throw new ActionNotAllowedException("{$warehouse->name} still holds stock. Transfer it to another warehouse before deactivating.");
        }

        return DB::transaction(function () use ($warehouse, $attributes): Warehouse {
            $warehouse->update($attributes);

            if ($warehouse->is_default) {
                $this->makeDefault($warehouse);
            }

            return $warehouse;
        });
    }

    public function delete(Warehouse $warehouse): void
    {
        if ($warehouse->is_default) {
            throw new ActionNotAllowedException('The default warehouse cannot be deleted. Make another warehouse the default first.');
        }

        if ($this->unitsIn($warehouse) > 0) {
            throw new ActionNotAllowedException("{$warehouse->name} still holds stock. Transfer it to another warehouse first.");
        }

        $warehouse->delete();
    }

    private function makeDefault(Warehouse $warehouse): void
    {
        Warehouse::query()->whereKeyNot($warehouse->id)->where('is_default', true)->update(['is_default' => false]);
        $warehouse->forceFill(['is_default' => true])->save();
    }

    private function unitsIn(Warehouse $warehouse): int
    {
        return (int) $warehouse->inventory()->sum('quantity');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return Arr::only($data, ['name', 'code', 'contact_person', 'phone', 'email', 'address', 'city', 'country', 'is_default', 'status']);
    }
}
