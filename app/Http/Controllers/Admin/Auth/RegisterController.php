<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\RegisterAdminRequest;
use App\Services\AdminService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin self-registration (only when ADMIN_REGISTRATION_ENABLED=true). New
 * accounts are inactive and role-less until a Super Admin approves them.
 */
class RegisterController extends Controller
{
    use FlashesToasts;

    public function create(): Response
    {
        return Inertia::render('Auth/Register', [
            'enabled' => (bool) config('cms.admin_registration_enabled'),
        ]);
    }

    public function store(RegisterAdminRequest $request, AdminService $admins): RedirectResponse
    {
        $admins->register($request->validated());

        $this->toast('Registration received. You can sign in once an administrator approves your account.');

        return redirect()->route('admin.login');
    }
}
