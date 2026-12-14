<?php

namespace App\Http\Resources;

use App\Services\RoleService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'guard_name' => $this->guard_name,
            'is_system' => RoleService::isSystemRole($this->resource),
            'permissions' => $this->whenLoaded('permissions', fn () => $this->permissions->pluck('name')),
            'accounts_count' => $this->when(isset($this->accounts_count), fn () => (int) $this->accounts_count),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
