<?php

namespace App\Http\Controllers\Api\V1\User\Auth;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\User\Auth\RegisterUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\AccountAuthenticator;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\NewAccessToken;

/**
 * Frontend user authentication. Credentials are only ever checked against the `users` table.
 */
class AuthController extends Controller
{
    public function __construct(private readonly AccountAuthenticator $auth) {}

    public function register(RegisterUserRequest $request, UserService $users): JsonResponse
    {
        $user = $users->register($request->validated(), $request->accountType());
        $token = $this->auth->issueToken($user, AuthGuard::User, $request->input('device_name'));

        return $this->tokenResponse($token, $user)->setStatusCode(Response::HTTP_CREATED);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $token = $this->auth->login(AuthGuard::User, $request->credentials(), $request, $request->input('device_name'));

        /** @var User $user */
        $user = $token->accessToken->tokenable;

        return $this->tokenResponse($token, $user);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->sessionPayload($request->user(AuthGuard::User->value)));
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request->user(AuthGuard::User->value));

        return response()->noContent();
    }

    private function tokenResponse(NewAccessToken $token, User $user): JsonResponse
    {
        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at,
            ...$this->sessionPayload($user),
        ]);
    }

    /**
     * @return array{data: array<string, mixed>}
     */
    private function sessionPayload(User $user): array
    {
        return [
            'data' => [
                'user' => new UserResource($user->loadMissing('roles')),
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name')->sort()->values(),
            ],
        ];
    }
}
