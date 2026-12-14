<?php

namespace App\Services;

use App\Enums\AdminRole;
use App\Enums\AuthGuard;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Admin;
use App\Services\Auth\AccountAuthenticator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Admin account management.
 *
 * Business rules enforced on top of route permissions:
 * - Only a Super Admin may create, modify, delete or assign the Super Admin role.
 * - Admins cannot deactivate, delete or demote themselves (prevents lockout).
 * - At least one active Super Admin must always remain.
 * - Non-super admins can only assign roles whose permissions they hold.
 */
class AdminService
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly AccountAuthenticator $tokens,
    ) {}

    /**
     * Self-registration: the account starts inactive and without roles until approved.
     *
     * @param  array{name: string, email: string, password: string, phone?: string|null}  $data
     */
    public function register(array $data): Admin
    {
        return Admin::create([
            ...Arr::only($data, ['name', 'email', 'password', 'phone']),
            'is_active' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Admin $actor): Admin
    {
        $roles = $data['roles'] ?? [];
        $this->ensureCanAssignRoles($roles, $actor);

        return DB::transaction(function () use ($data, $roles): Admin {
            $admin = Admin::create(Arr::only($data, ['name', 'email', 'password', 'phone', 'is_active']));
            $admin->syncRoles($roles);

            return $admin;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Admin $admin, array $data, Admin $actor): Admin
    {
        $this->ensureCanManage($admin, $actor);

        $isSelf = $admin->is($actor);
        $deactivating = array_key_exists('is_active', $data) && ! $data['is_active'] && $admin->is_active;

        if ($isSelf && $deactivating) {
            throw new ActionNotAllowedException('You cannot deactivate your own account.');
        }

        if (array_key_exists('roles', $data)) {
            $this->ensureCanAssignRoles(array_diff($data['roles'], $admin->getRoleNames()->all()), $actor);
            $this->ensureSuperAdminRemains($admin, $data['roles'], $data['is_active'] ?? $admin->is_active);

            if ($isSelf && $admin->isSuperAdmin() && ! in_array(AdminRole::SuperAdmin->value, $data['roles'], true)) {
                throw new ActionNotAllowedException('You cannot remove the Super Admin role from yourself.');
            }
        } elseif ($deactivating) {
            $this->ensureSuperAdminRemains($admin, $admin->getRoleNames()->all(), false);
        }

        $attributes = Arr::only($data, ['name', 'email', 'phone', 'is_active']);

        if (filled($data['password'] ?? null)) {
            $attributes['password'] = $data['password'];
        }

        return DB::transaction(function () use ($admin, $data, $attributes, $deactivating): Admin {
            $admin->update($attributes);

            if (array_key_exists('roles', $data)) {
                $admin->syncRoles($data['roles']);
            }

            if ($deactivating || array_key_exists('password', $attributes)) {
                $this->tokens->revokeAllTokens($admin);
            }

            return $admin;
        });
    }

    public function delete(Admin $admin, Admin $actor): void
    {
        if ($admin->is($actor)) {
            throw new ActionNotAllowedException('You cannot delete your own account.');
        }

        $this->ensureCanManage($admin, $actor);
        $this->ensureSuperAdminRemains($admin, [], false);

        DB::transaction(function () use ($admin): void {
            $this->tokens->revokeAllTokens($admin);
            $admin->delete();
        });
    }

    private function ensureCanManage(Admin $target, Admin $actor): void
    {
        if ($target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            throw new ActionNotAllowedException('Only a Super Admin can manage Super Admin accounts.');
        }
    }

    /**
     * @param  iterable<string>  $roleNames
     */
    private function ensureCanAssignRoles(iterable $roleNames, Admin $actor): void
    {
        $roleNames = collect($roleNames)->values();

        if ($roleNames->isEmpty() || $actor->isSuperAdmin()) {
            return;
        }

        if ($roleNames->contains(AdminRole::SuperAdmin->value)) {
            throw new ActionNotAllowedException('Only a Super Admin can assign the Super Admin role.');
        }

        $permissions = Role::query()
            ->where('guard_name', AuthGuard::Admin->value)
            ->whereIn('name', $roleNames)
            ->with('permissions:id,name')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->unique();

        $this->roles->ensureActorHoldsPermissions($actor, $permissions);
    }

    /**
     * Prevent the last active Super Admin from losing that status.
     *
     * @param  list<string>  $newRoles
     */
    private function ensureSuperAdminRemains(Admin $admin, array $newRoles, bool $willBeActive): void
    {
        if (! $admin->isSuperAdmin()) {
            return;
        }

        $remainsSuperAdmin = $willBeActive && in_array(AdminRole::SuperAdmin->value, $newRoles, true);

        if ($remainsSuperAdmin) {
            return;
        }

        $otherActiveSuperAdmins = Admin::role(AdminRole::SuperAdmin->value, AuthGuard::Admin->value)
            ->where('is_active', true)
            ->whereKeyNot($admin->getKey())
            ->exists();

        if (! $otherActiveSuperAdmins) {
            throw new ActionNotAllowedException('At least one active Super Admin must remain.');
        }
    }
}
