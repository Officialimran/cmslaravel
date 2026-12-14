<?php

namespace App\Services;

use App\Exceptions\ActionNotAllowedException;
use App\Models\CustomerGroup;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Customer groups. At most one group is the default (new customers join it); the default group
 * cannot be deactivated or deleted. Deleting a group leaves its customers without a group.
 */
class CustomerGroupService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CustomerGroup
    {
        return DB::transaction(fn (): CustomerGroup => $this->save(new CustomerGroup, $data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CustomerGroup $group, array $data): CustomerGroup
    {
        return DB::transaction(fn (): CustomerGroup => $this->save($group, $data));
    }

    public function delete(CustomerGroup $group): void
    {
        if ($group->is_default) {
            throw new ActionNotAllowedException('The default customer group cannot be deleted. Make another group the default first.');
        }

        $group->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(CustomerGroup $group, array $data): CustomerGroup
    {
        $wasDefault = $group->exists && $group->is_default;
        $group->fill(Arr::only($data, ['name', 'slug', 'description', 'status']));
        $group->is_default = $wasDefault || (bool) ($data['is_default'] ?? false);

        if ($group->is_default && (int) $group->status !== 1) {
            throw new ActionNotAllowedException('The default customer group must stay active.');
        }

        if ($group->is_default) {
            CustomerGroup::query()->whereKeyNot($group->id ?? 0)->update(['is_default' => false]);
        }

        $group->save();

        return $group;
    }
}
