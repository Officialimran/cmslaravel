<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRoleRequest;
use App\Http\Resources\RoleResource;
use App\Services\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Spatie\Permission\Models\Role;

/**
 * Role management for both guards. Route-level permissions: roles.{view,create,update,delete}.
 */
class RoleController extends Controller
{
    public function __construct(private readonly RoleService $roles) {}

    /**
     * List roles, optionally filtered by guard (?guard=admin|user).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return RoleResource::collection(
            $this->roles->listWithCounts(AuthGuard::tryFrom($request->string('guard')->toString()))
        );
    }

    public function store(SaveRoleRequest $request): JsonResponse
    {
        $role = $this->roles->create(
            $request->validated('name'),
            $request->targetGuard(),
            $request->validated('permissions', []),
            $request->user(AuthGuard::Admin->value),
        );

        return (new RoleResource($role->load('permissions:id,name')))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Role $role): RoleResource
    {
        return new RoleResource($role->load('permissions:id,name'));
    }

    public function update(SaveRoleRequest $request, Role $role): RoleResource
    {
        $role = $this->roles->update(
            $role,
            $request->validated('name'),
            $request->has('permissions') ? $request->validated('permissions', []) : null,
            $request->user(AuthGuard::Admin->value),
        );

        return new RoleResource($role->load('permissions:id,name'));
    }

    public function destroy(Role $role): Response
    {
        $this->roles->delete($role);

        return response()->noContent();
    }
}
