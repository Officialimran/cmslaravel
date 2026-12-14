<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePermissionRequest;
use App\Http\Resources\PermissionResource;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;

/**
 * Permission management page. Route permissions: permissions.{view,create,delete}.
 */
class PermissionController extends Controller
{
    use FlashesToasts;

    public function index(Request $request): Response
    {
        $guard = AuthGuard::tryFrom($request->string('guard')->toString()) ?? AuthGuard::Admin;

        return Inertia::render('Permissions/Index', [
            'guard' => $guard->value,
            'permissions' => PermissionResource::collection(
                Permission::query()->where('guard_name', $guard->value)->orderBy('name')->get()
            )->resolve($request),
        ]);
    }

    public function store(StorePermissionRequest $request): RedirectResponse
    {
        $permission = Permission::create($request->validated());
        $this->toast("Permission \"{$permission->name}\" created.");

        return back();
    }

    public function destroy(Permission $permission, PermissionService $permissions): RedirectResponse
    {
        $permissions->delete($permission);
        $this->toast('Permission deleted.');

        return back();
    }
}
