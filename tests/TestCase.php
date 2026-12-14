<?php

namespace Tests;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Created accounts are refreshed so they carry every column (including DB defaults),
     * exactly like an account the session guard loads. `actingAs()` clears
     * `wasRecentlyCreated`, so a non-refreshed factory model would trip strict mode's
     * missing-attribute check when serialized.
     */
    protected function createAdmin(AdminRole $role = AdminRole::SuperAdmin, array $attributes = []): Admin
    {
        return Admin::factory()->withRole($role)->create($attributes)->refresh();
    }

    protected function createUser(UserRole $role = UserRole::Customer, array $attributes = []): User
    {
        return User::factory()->withRole($role)->create($attributes)->refresh();
    }

    /**
     * Issue a real Sanctum token through the same path the login endpoint uses.
     */
    protected function adminToken(Admin $admin): string
    {
        return $admin->createToken('test', ['admin'])->plainTextToken;
    }

    protected function userToken(User $user): string
    {
        return $user->createToken('test', ['user'])->plainTextToken;
    }

    /**
     * Send subsequent requests with the given admin's bearer token.
     */
    protected function asAdmin(Admin $admin): static
    {
        return $this->withToken($this->adminToken($admin));
    }

    /**
     * Guards cache the resolved account for the lifetime of the app instance;
     * reset them so the next request re-authenticates from its token.
     */
    protected function forgetGuards(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }
}
