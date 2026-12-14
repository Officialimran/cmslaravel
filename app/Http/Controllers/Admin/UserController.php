<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/**
 * Frontend user management page. Route permissions: users.{view,create,update,delete}.
 */
class UserController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly UserService $users) {}

    public function index(Request $request): Response
    {
        $users = User::query()
            ->with('roles')
            ->filter($request->only(['search', 'role', 'status']))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Users/Index', [
            'users' => UserResource::collection($users),
            'filters' => $request->only(['search', 'role', 'status']),
            'roles' => Role::query()->where('guard_name', AuthGuard::User->value)->orderBy('id')->pluck('name'),
        ]);
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        $this->users->create($request->validated());
        $this->toast('User created.');

        return back();
    }

    public function update(SaveUserRequest $request, User $user): RedirectResponse
    {
        $this->users->update($user, $request->validated());
        $this->toast('User updated.');

        return back();
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->users->delete($user);
        $this->toast('User deleted.');

        return back();
    }
}
