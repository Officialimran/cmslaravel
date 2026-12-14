<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePermissionRequest;
use App\Http\Resources\PermissionResource;
use App\Services\PermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Spatie\Permission\Models\Permission;

/**
 * Permission management. Route-level permissions: permissions.{view,create,delete}.
 */
class PermissionController extends Controller
{
    /**
     * List permissions, optionally filtered by guard (?guard=admin|user).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $permissions = Permission::query()
            ->when(
                AuthGuard::tryFrom($request->string('guard')->toString()),
                fn ($query, AuthGuard $guard) => $query->where('guard_name', $guard->value),
            )
            ->orderBy('guard_name')
            ->orderBy('name')
            ->get();

        return PermissionResource::collection($permissions);
    }

    public function store(StorePermissionRequest $request): JsonResponse
    {
        $permission = Permission::create($request->validated());

        return (new PermissionResource($permission))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function destroy(Permission $permission, PermissionService $permissions): Response
    {
        $permissions->delete($permission);

        return response()->noContent();
    }
}
