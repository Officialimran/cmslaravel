<?php

namespace Tests\Feature\Auth;

use App\Enums\AdminRole;
use App\Models\Admin;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_admin_can_log_in_and_receives_roles_and_permissions(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor, ['email' => 'editor@example.com']);

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'editor@example.com',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'expires_at', 'data' => ['admin' => ['id', 'email'], 'roles', 'permissions']])
            ->assertJsonPath('data.roles', ['Editor'])
            ->assertJsonPath('data.is_super_admin', false);

        $this->assertContains('posts.create', $response->json('data.permissions'));
        $this->assertNotContains('admins.view', $response->json('data.permissions'));
        $this->assertNotNull($admin->fresh()->last_login_at);
    }

    public function test_super_admin_receives_every_admin_permission(): void
    {
        $this->createAdmin(AdminRole::SuperAdmin, ['email' => 'root@example.com']);

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'root@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.is_super_admin', true)
            ->assertJsonCount(count(AdminRole::SuperAdmin->defaultPermissions()), 'data.permissions');
    }

    public function test_login_fails_with_an_incorrect_password(): void
    {
        $this->createAdmin(AdminRole::Admin, ['email' => 'admin@example.com']);

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'admin@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'These credentials do not match our records.']);
    }

    public function test_inactive_admin_cannot_log_in(): void
    {
        Admin::factory()->inactive()->withRole(AdminRole::Admin)->create(['email' => 'inactive@example.com']);

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'inactive@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'This account is not active.']);
    }

    public function test_login_is_throttled_after_too_many_failed_attempts(): void
    {
        config(['cms.login_max_attempts' => 3]);
        $this->createAdmin(AdminRole::Admin, ['email' => 'admin@example.com']);

        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/v1/admin/auth/login', ['email' => 'admin@example.com', 'password' => 'wrong']);
        }

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'admin@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'Too many login attempts.']);
    }

    public function test_admin_can_log_out_which_revokes_the_token(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor);
        $token = $this->adminToken($admin);

        $this->withToken($token)->postJson('/api/v1/admin/auth/logout')->assertNoContent();

        $this->assertSame(0, $admin->tokens()->count());
        $this->forgetGuards()->withToken($token)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
    }

    public function test_admin_registration_is_disabled_by_default(): void
    {
        $this->postJson('/api/v1/admin/auth/register', [
            'name' => 'New Admin',
            'email' => 'new@example.com',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
        ])->assertForbidden();

        $this->assertDatabaseMissing('admins', ['email' => 'new@example.com']);
    }

    public function test_registered_admin_is_inactive_and_cannot_log_in_until_approved(): void
    {
        config(['cms.admin_registration_enabled' => true]);

        $this->postJson('/api/v1/admin/auth/register', [
            'name' => 'New Admin',
            'email' => 'new@example.com',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
        ])->assertCreated()->assertJsonPath('data.is_active', false);

        $admin = Admin::where('email', 'new@example.com')->firstOrFail();
        $this->assertFalse($admin->is_active);
        $this->assertCount(0, $admin->roles);

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'new@example.com', 'password' => 'Secret123'])
            ->assertUnprocessable();
    }

    public function test_changing_password_revokes_other_sessions(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor);
        $otherToken = $this->adminToken($admin);
        $currentToken = $this->adminToken($admin);

        $this->withToken($currentToken)->putJson('/api/v1/admin/profile/password', [
            'current_password' => 'password',
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ])->assertOk();

        $this->forgetGuards()->withToken($otherToken)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
        $this->forgetGuards()->withToken($currentToken)->getJson('/api/v1/admin/auth/me')->assertOk();
    }
}
