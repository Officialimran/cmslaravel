<?php

namespace App\Services;

use App\Enums\AdminRole;
use App\Enums\AuthGuard;
use App\Enums\UserRole;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Role management rules.
 *
 * - System roles (defined in the AdminRole / UserRole enums) cannot be renamed or deleted.
 * - The Super Admin role is immutable: it implicitly holds every permission.
 * - Non-super admins cannot grant permissions they do not hold themselves
 *   (prevents privilege escalation through role editing).
 */
class RoleService
{
    public static function isSystemRole(Role $role): bool
    {
        $systemRoles = $role->guard_name === AuthGuard::Admin->value
            ? AdminRole::values()
            : UserRole::values();

        return in_array($role->name, $systemRoles, true);
    }

    public static function isSuperAdminRole(Role $role): bool
    {
        return $role->guard_name === AuthGuard::Admin->value
            && $role->name === AdminRole::SuperAdmin->value;
    }

    /**
     * @param  list<string>  $permissions
     */
    public function create(string $name, string $guard, array $permissions, Admin $actor): Role
    {
        if ($guard === AuthGuard::Admin->value) {
            $this->ensureActorHoldsPermissions($actor, $permissions);
        }

        return DB::transaction(function () use ($name, $guard, $permissions): Role {
            $role = Role::create(['name' => $name, 'guard_name' => $guard]);
            $role->syncPermissions($permissions);

            return $role;
        });
    }

    /**
     * @param  list<string>|null  $permissions  Null leaves permissions unchanged.
     */
    public function update(Role $role, string $name, ?array $permissions, Admin $actor): Role
    {
        if (self::isSuperAdminRole($role)) {
            throw new ActionNotAllowedException('The Super Admin role cannot be modified.');
        }

        if ($name !== $role->name && self::isSystemRole($role)) {
            throw new ActionNotAllowedException('System roles cannot be renamed.');
        }

        if ($permissions !== null && $role->guard_name === AuthGuard::Admin->value) {
            $currentPermissions = $role->permissions()->pluck('name')->all();
            $this->ensureActorHoldsPermissions($actor, array_diff($permissions, $currentPermissions));
        }

        return DB::transaction(function () use ($role, $name, $permissions): Role {
            $role->update(['name' => $name]);

            if ($permissions !== null) {
                $role->syncPermissions($permissions);
            }

            return $role;
        });
    }

    public function delete(Role $role): void
    {
        if (self::isSystemRole($role)) {
            throw new ActionNotAllowedException('System roles cannot be deleted.');
        }

        $role->delete();
    }

    /**
     * Roles (optionally for one guard) with their permissions and an `accounts_count` attribute.
     *
     * @return EloquentCollection<int, Role>
     */
    public function listWithCounts(?AuthGuard $guard = null): EloquentCollection
    {
        $roles = Role::query()
            ->with('permissions:id,name')
            ->when($guard, fn ($query, AuthGuard $guard) => $query->where('guard_name', $guard->value))
            ->orderBy('guard_name')
            ->orderBy('id')
            ->get();

        $counts = $this->accountCounts($roles);
        $roles->each(fn (Role $role) => $role->setAttribute('accounts_count', $counts->get($role->id, 0)));

        return $roles;
    }

    /**
     * Number of accounts (admins or users) assigned to each role, keyed by role id.
     *
     * @param  iterable<Role>  $roles
     * @return Collection<int, int>
     */
    public function accountCounts(iterable $roles): Collection
    {
        $roleIds = collect($roles)->pluck('id');

        return DB::table(config('permission.table_names.model_has_roles'))
            ->whereIn(config('permission.column_names.role_pivot_key') ?? 'role_id', $roleIds)
            ->selectRaw('role_id, count(*) as total')
            ->groupBy('role_id')
            ->pluck('total', 'role_id')
            ->map(fn (mixed $total): int => (int) $total);
    }

    /**
     * Ensure a non-super admin only grants admin-guard permissions they hold themselves.
     *
     * @param  iterable<string>  $permissions
     */
    public function ensureActorHoldsPermissions(Admin $actor, iterable $permissions): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $held = $actor->getAllPermissions()->pluck('name');
        $missing = collect($permissions)->diff($held);

        if ($missing->isNotEmpty()) {
            throw new ActionNotAllowedException(
                'You cannot grant permissions you do not have: '.$missing->implode(', ').'.'
            );
        }
    }
}
