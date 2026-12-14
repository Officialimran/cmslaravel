<?php

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\AuthGuard;
use App\Enums\UserPermission;
use App\Exceptions\ActionNotAllowedException;
use Spatie\Permission\Models\Permission;

/**
 * Permission management rules. Built-in permissions (declared in the
 * AdminPermission / UserPermission enums) are referenced by code and routes,
 * so they cannot be deleted at runtime.
 */
class PermissionService
{
    public static function isBuiltIn(Permission $permission): bool
    {
        return $permission->guard_name === AuthGuard::Admin->value
            ? AdminPermission::tryFrom($permission->name) !== null
            : UserPermission::tryFrom($permission->name) !== null;
    }

    public function delete(Permission $permission): void
    {
        if (self::isBuiltIn($permission)) {
            throw new ActionNotAllowedException('Built-in permissions cannot be deleted.');
        }

        $permission->delete();
    }
}
