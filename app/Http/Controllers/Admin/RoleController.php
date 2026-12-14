<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRoleRequest;
use App\Http\Resources\PermissionResource;
use App\Http\Resources\RoleResource;
use App\Services\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Role management pages for both guards. Route permissions: roles.{view,create,update,delete}.
 */
class RoleController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly RoleService $roles) {}

    public function index(Request $request): Response
    {
        $guard = $this->guardFrom($request);

        return Inertia::render('Roles/Index', [
            'guard' => $guard->value,
            'roles' => RoleResource::collection($this->roles->listWithCounts($guard))->resolve($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null, $this->guardFrom($request));
    }

    public function store(SaveRoleRequest $request): RedirectResponse
    {
        $role = $this->roles->create(
            $request->validated('name'),
            $request->targetGuard(),
            $request->validated('permissions', []),
            $request->user(),
        );

        $this->toast('Role created.');

        return redirect()->route('admin.roles.index', ['guard' => $role->guard_name]);
    }

    public function edit(Request $request, Role $role): Response
    {
        return $this->form($request, $role, AuthGuard::from($role->guard_name));
    }

    public function update(SaveRoleRequest $request, Role $role): RedirectResponse
    {
        $this->roles->update(
            $role,
            $request->validated('name'),
            $request->validated('permissions', []),
            $request->user(),
        );

        $this->toast('Role updated.');

        return redirect()->route('admin.roles.index', ['guard' => $role->guard_name]);
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->roles->delete($role);
        $this->toast('Role deleted.');

        return back();
    }

    private function form(Request $request, ?Role $role, AuthGuard $guard): Response
    {
        return Inertia::render('Roles/Form', [
            'role' => $role ? (new RoleResource($role->load('permissions:id,name')))->resolve($request) : null,
            'guard' => $guard->value,
            'permissions' => PermissionResource::collection(
                Permission::query()->where('guard_name', $guard->value)->orderBy('name')->get()
            )->resolve($request),
        ]);
    }

    private function guardFrom(Request $request): AuthGuard
    {
        return AuthGuard::tryFrom($request->string('guard')->toString()) ?? AuthGuard::Admin;
    }
}
