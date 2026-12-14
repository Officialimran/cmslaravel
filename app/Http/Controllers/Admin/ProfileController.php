<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\UpdateAdminProfileRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Services\Auth\AccountAuthenticator;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    use FlashesToasts;

    public function edit(): Response
    {
        return Inertia::render('Profile');
    }

    public function update(UpdateAdminProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        $this->toast('Profile updated.');

        return back();
    }

    /**
     * Change password. Other browser sessions are signed out by the AuthenticateSession
     * middleware (the stored password hash no longer matches) and API tokens are revoked.
     */
    public function password(UpdatePasswordRequest $request, AccountAuthenticator $tokens): RedirectResponse
    {
        $admin = $request->user();
        $admin->update(['password' => $request->validated('password')]);

        $tokens->revokeAllTokens($admin);

        $this->toast('Password updated. Your other sessions have been signed out.');

        return back();
    }
}
