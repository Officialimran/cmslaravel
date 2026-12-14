<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveAdminRequest;
use App\Http\Resources\AdminResource;
use App\Models\Admin;
use App\Services\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Admin account management. Route-level permissions: admins.{view,create,update,delete}.
 */
class AdminController extends Controller
{
    public function __construct(private readonly AdminService $admins) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $admins = Admin::query()
            ->with('roles')
            ->filter($request->only(['search', 'role', 'status']))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return AdminResource::collection($admins);
    }

    public function store(SaveAdminRequest $request): JsonResponse
    {
        $admin = $this->admins->create($request->validated(), $request->user(AuthGuard::Admin->value));

        return (new AdminResource($admin->load('roles')))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Admin $admin): AdminResource
    {
        return new AdminResource($admin->load('roles'));
    }

    public function update(SaveAdminRequest $request, Admin $admin): AdminResource
    {
        $admin = $this->admins->update($admin, $request->validated(), $request->user(AuthGuard::Admin->value));

        return new AdminResource($admin->load('roles'));
    }

    public function destroy(Request $request, Admin $admin): Response
    {
        $this->admins->delete($admin, $request->user(AuthGuard::Admin->value));

        return response()->noContent();
    }
}
