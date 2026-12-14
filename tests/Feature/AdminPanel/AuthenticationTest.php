<?php

namespace Tests\Feature\AdminPanel;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Models\Admin;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Session-based sign-in for the Inertia admin panel (guard `admin_web`).
 */
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_login_page_is_rendered(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login')->where('canRegister', false)->where('auth', null));
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_admin_can_log_in_and_is_sent_to_their_home_section(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor, ['email' => 'editor@example.com']);

        $this->post('/admin/login', ['email' => 'editor@example.com', 'password' => 'password'])
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin, Admin::WEB_GUARD);
        $this->get('/admin')->assertRedirect('/admin/dashboard');
    }

    public function test_admin_without_any_module_permission_lands_on_their_profile(): void
    {
        $this->actingAs(Admin::factory()->create(), Admin::WEB_GUARD)
            ->get('/admin')
            ->assertRedirect('/admin/profile');
    }

    public function test_login_fails_with_an_incorrect_password(): void
    {
        $this->createAdmin(AdminRole::Admin, ['email' => 'admin@example.com']);

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'wrong'])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);

        $this->assertGuest(Admin::WEB_GUARD);
    }

    public function test_inactive_admin_cannot_log_in(): void
    {
        Admin::factory()->inactive()->withRole(AdminRole::Admin)->create(['email' => 'inactive@example.com']);

        $this->post('/admin/login', ['email' => 'inactive@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest(Admin::WEB_GUARD);
    }

    public function test_frontend_user_credentials_cannot_sign_in_to_the_panel(): void
    {
        $this->createUser(UserRole::Customer, ['email' => 'customer@example.com']);

        $this->post('/admin/login', ['email' => 'customer@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest(Admin::WEB_GUARD);
    }

    public function test_a_signed_in_frontend_user_cannot_open_the_panel(): void
    {
        $this->actingAs($this->createUser(), 'web')
            ->get('/admin/dashboard')
            ->assertRedirect('/admin/login');
    }

    public function test_an_admin_api_token_does_not_authenticate_the_panel(): void
    {
        $this->withToken($this->adminToken($this->createAdmin()))
            ->get('/admin/dashboard')
            ->assertRedirect('/admin/login');
    }

    public function test_admin_can_log_out(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor);

        $this->actingAs($admin, Admin::WEB_GUARD)
            ->post('/admin/logout')
            ->assertRedirect('/admin/login');

        $this->assertGuest(Admin::WEB_GUARD);
    }

    public function test_an_admin_deactivated_mid_session_is_signed_out(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor);
        $this->actingAs($admin, Admin::WEB_GUARD);
        $admin->update(['is_active' => false]);

        $this->get('/admin/dashboard')
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors(['email' => 'This account is not active. Please contact support.']);

        $this->assertGuest(Admin::WEB_GUARD);
    }

    public function test_signed_in_admins_are_redirected_away_from_the_login_page(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->get('/admin/login')
            ->assertRedirect('/admin');
    }

    public function test_registration_is_rejected_when_disabled(): void
    {
        $this->from('/admin/register')
            ->post('/admin/register', [
                'name' => 'New Admin',
                'email' => 'new@example.com',
                'password' => 'Secret123',
                'password_confirmation' => 'Secret123',
            ])
            ->assertRedirect('/admin/register')
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertDatabaseMissing('admins', ['email' => 'new@example.com']);
    }

    public function test_registration_creates_an_inactive_admin_when_enabled(): void
    {
        config(['cms.admin_registration_enabled' => true]);

        $this->post('/admin/register', [
            'name' => 'New Admin',
            'email' => 'new@example.com',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
        ])->assertRedirect('/admin/login');

        $this->assertDatabaseHas('admins', ['email' => 'new@example.com', 'is_active' => false]);
        $this->assertGuest(Admin::WEB_GUARD);
    }

    public function test_changing_password_revokes_api_tokens(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor);
        $this->adminToken($admin);

        $this->actingAs($admin, Admin::WEB_GUARD)
            ->from('/admin/profile')
            ->put('/admin/profile/password', [
                'current_password' => 'password',
                'password' => 'NewSecret123',
                'password_confirmation' => 'NewSecret123',
            ])
            ->assertRedirect('/admin/profile')
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $admin->tokens()->count());
    }
}
