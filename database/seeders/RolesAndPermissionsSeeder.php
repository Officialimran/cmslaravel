<?php

namespace Database\Seeders;

use App\Enums\AdminPermission;
use App\Enums\AdminRole;
use App\Enums\AuthGuard;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the system roles and permissions for both guards. Safe to run repeatedly.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seedGuard(AuthGuard::Admin, AdminPermission::values(), AdminRole::cases());
        $this->seedGuard(AuthGuard::User, UserPermission::values(), UserRole::cases());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<AdminRole>|list<UserRole>  $roles
     */
    private function seedGuard(AuthGuard $guard, array $permissions, array $roles): void
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, $guard->value);
        }

        foreach ($roles as $role) {
            Role::findOrCreate($role->value, $guard->value)
                ->syncPermissions($role->defaultPermissions());
        }
    }
}
