<?php

namespace Tests\Feature\Auth;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin and frontend-user authentication must be completely independent.
 */
class GuardIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_user_token_cannot_access_admin_routes(): void
    {
        $user = $this->createUser(UserRole::Customer);

        $this->withToken($this->userToken($user))
            ->getJson('/api/v1/admin/auth/me')
            ->assertUnauthorized();
    }

    public function test_admin_token_cannot_access_user_routes(): void
    {
        $admin = $this->createAdmin(AdminRole::SuperAdmin);

        $this->withToken($this->adminToken($admin))
            ->getJson('/api/v1/user/auth/me')
            ->assertUnauthorized();
    }

    public function test_user_credentials_cannot_be_used_on_the_admin_login(): void
    {
        $this->createUser(UserRole::Customer, ['email' => 'shared@example.com']);

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'shared@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_same_email_in_both_tables_authenticates_each_account_separately(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor, ['email' => 'shared@example.com', 'password' => 'AdminPass1']);
        $user = $this->createUser(UserRole::Customer, ['email' => 'shared@example.com', 'password' => 'UserPass1']);

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'shared@example.com', 'password' => 'UserPass1'])
            ->assertUnprocessable();

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'shared@example.com', 'password' => 'AdminPass1'])
            ->assertOk()
            ->assertJsonPath('data.admin.id', $admin->id);

        $this->postJson('/api/v1/user/auth/login', ['email' => 'shared@example.com', 'password' => 'UserPass1'])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_deactivated_admin_token_is_rejected_and_revoked(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor);
        $token = $this->adminToken($admin);
        $admin->update(['is_active' => false]);

        $this->withToken($token)->getJson('/api/v1/admin/auth/me')->assertForbidden();

        $this->assertSame(0, $admin->tokens()->count());
    }

    public function test_banned_user_token_is_rejected(): void
    {
        $user = $this->createUser();
        $token = $this->userToken($user);
        $user->update(['status' => UserStatus::Banned]);

        $this->withToken($token)->getJson('/api/v1/user/auth/me')->assertForbidden();
    }
}
