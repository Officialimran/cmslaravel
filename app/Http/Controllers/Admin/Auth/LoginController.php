<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Admin;
use App\Services\Auth\AccountAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin panel sign-in (session guard `admin_web`, `admins` table only).
 */
class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canRegister' => (bool) config('cms.admin_registration_enabled'),
        ]);
    }

    /**
     * Credentials, throttling and the active-account check are shared with the API login.
     */
    public function store(LoginRequest $request, AccountAuthenticator $authenticator): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $authenticator->attempt(AuthGuard::Admin, $request->credentials(), $request);

        Auth::guard(Admin::WEB_GUARD)->login($admin, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('admin.home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard(Admin::WEB_GUARD)->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
