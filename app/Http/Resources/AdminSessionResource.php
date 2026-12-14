<?php

namespace App\Http\Resources;

use App\Enums\AuthGuard;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Permission;

/**
 * The signed-in admin together with their effective roles and permissions.
 * The admin panel uses this to build permission-based navigation.
 *
 * @mixin Admin
 */
class AdminSessionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isSuperAdmin = $this->resource->isSuperAdmin();

        $permissions = $isSuperAdmin
            ? Permission::query()->where('guard_name', AuthGuard::Admin->value)->orderBy('name')->pluck('name')
            : $this->resource->getAllPermissions()->pluck('name')->sort()->values();

        return [
            // Resolved to a plain array: Inertia would otherwise wrap a nested resource as {data: ...}.
            'admin' => (new AdminResource($this->resource->loadMissing('roles')))->resolve($request),
            'roles' => $this->resource->getRoleNames(),
            'permissions' => $permissions,
            'is_super_admin' => $isSuperAdmin,
        ];
    }
}
