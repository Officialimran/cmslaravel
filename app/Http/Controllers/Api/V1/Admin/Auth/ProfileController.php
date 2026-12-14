<?php

namespace App\Http\Controllers\Api\V1\Admin\Auth;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\UpdateAdminProfileRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Resources\AdminSessionResource;
use App\Services\Auth\AccountAuthenticator;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    public function update(UpdateAdminProfileRequest $request): AdminSessionResource
    {
        $admin = $request->user(AuthGuard::Admin->value);
        $admin->update($request->validated());

        return new AdminSessionResource($admin);
    }

    /**
     * Change password and sign out every other device.
     */
    public function password(UpdatePasswordRequest $request, AccountAuthenticator $tokens): JsonResponse
    {
        $admin = $request->user(AuthGuard::Admin->value);
        $admin->update(['password' => $request->validated('password')]);

        $tokens->revokeAllTokens($admin, exceptCurrent: true);

        return response()->json(['message' => 'Password updated. Other sessions have been signed out.']);
    }
}
