<?php

namespace App\Http\Controllers\Api\V1\User\Auth;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Requests\User\Auth\UpdateUserProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AccountAuthenticator;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    public function update(UpdateUserProfileRequest $request): UserResource
    {
        $user = $request->user(AuthGuard::User->value);
        $user->update($request->validated());

        return new UserResource($user->loadMissing('roles'));
    }

    /**
     * Change password and sign out every other device.
     */
    public function password(UpdatePasswordRequest $request, AccountAuthenticator $tokens): JsonResponse
    {
        $user = $request->user(AuthGuard::User->value);
        $user->update(['password' => $request->validated('password')]);

        $tokens->revokeAllTokens($user, exceptCurrent: true);

        return response()->json(['message' => 'Password updated. Other sessions have been signed out.']);
    }
}
