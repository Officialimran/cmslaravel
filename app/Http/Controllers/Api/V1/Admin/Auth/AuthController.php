<?php

namespace App\Http\Controllers\Api\V1\Admin\Auth;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\RegisterAdminRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\AdminResource;
use App\Http\Resources\AdminSessionResource;
use App\Models\Admin;
use App\Services\AdminService;
use App\Services\Auth\AccountAuthenticator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Admin authentication. Credentials are only ever checked against the `admins` table.
 */
class AuthController extends Controller
{
    public function __construct(private readonly AccountAuthenticator $auth) {}

    /**
     * Self-registration (disabled unless ADMIN_REGISTRATION_ENABLED=true).
     * The new account must be activated by a Super Admin before it can sign in.
     */
    public function register(RegisterAdminRequest $request, AdminService $admins): JsonResponse
    {
        $admin = $admins->register($request->validated());

        return (new AdminResource($admin))
            ->additional(['message' => 'Registration received. Your account will be available once an administrator approves it.'])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $token = $this->auth->login(AuthGuard::Admin, $request->credentials(), $request, $request->input('device_name', 'admin-panel'));

        /** @var Admin $admin */
        $admin = $token->accessToken->tokenable;

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at,
            'data' => new AdminSessionResource($admin),
        ]);
    }

    public function me(Request $request): AdminSessionResource
    {
        return new AdminSessionResource($request->user(AuthGuard::Admin->value));
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request->user(AuthGuard::Admin->value));

        return response()->noContent();
    }
}
