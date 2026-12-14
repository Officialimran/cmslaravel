<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminRole;
use App\Enums\AuthGuard;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveAdminRequest;
use App\Http\Resources\AdminResource;
use App\Models\Admin;
use App\Services\AdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/**
 * Admin account management page. Route permissions: admins.{view,create,update,delete}.
 */
class AdminController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly AdminService $admins) {}

    public function index(Request $request): Response
    {
        /** @var Admin $actor */
        $actor = $request->user();

        $admins = Admin::query()
            ->with('roles')
            ->filter($request->only(['search', 'role', 'status']))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Admins/Index', [
            'admins' => AdminResource::collection($admins),
            'filters' => $request->only(['search', 'role', 'status']),
            'roles' => Role::query()->where('guard_name', AuthGuard::Admin->value)->orderBy('id')->pluck('name'),
            // Only Super Admins may hand out the Super Admin role (also enforced by AdminService).
            'assignableRoles' => Role::query()
                ->where('guard_name', AuthGuard::Admin->value)
                ->when(! $actor->isSuperAdmin(), fn ($query) => $query->where('name', '!=', AdminRole::SuperAdmin->value))
                ->orderBy('id')
                ->pluck('name'),
        ]);
    }

    public function store(SaveAdminRequest $request): RedirectResponse
    {
        $this->admins->create($request->validated(), $request->user());
        $this->toast('Admin created.');

        return back();
    }

    public function update(SaveAdminRequest $request, Admin $admin): RedirectResponse
    {
        $this->admins->update($admin, $request->validated(), $request->user());
        $this->toast('Admin updated.');

        return back();
    }

    public function destroy(Request $request, Admin $admin): RedirectResponse
    {
        $this->admins->delete($admin, $request->user());
        $this->toast('Admin deleted.');

        return back();
    }
}
