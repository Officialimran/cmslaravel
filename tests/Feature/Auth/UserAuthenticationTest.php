<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_user_can_register_as_a_customer_by_default(): void
    {
        $response = $this->postJson('/api/v1/user/auth/register', [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['token', 'data' => ['user' => ['id', 'email'], 'roles', 'permissions']])
            ->assertJsonPath('data.roles', ['Customer']);

        $this->assertTrue(User::where('email', 'jane@example.com')->firstOrFail()->hasRole('Customer'));
    }

    public function test_user_can_register_as_a_subscriber(): void
    {
        $this->postJson('/api/v1/user/auth/register', [
            'name' => 'Sam',
            'email' => 'sam@example.com',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'account_type' => 'Subscriber',
        ])->assertCreated()->assertJsonPath('data.roles', ['Subscriber']);
    }

    public function test_registration_requires_valid_input(): void
    {
        $this->postJson('/api/v1/user/auth/register', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_registration_rejects_a_weak_password(): void
    {
        $this->postJson('/api/v1/user/auth/register', [
            'name' => 'Jane',
            'email' => 'jane@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_user_can_log_in_and_out(): void
    {
        $user = $this->createUser(UserRole::Subscriber, ['email' => 'sub@example.com']);

        $token = $this->postJson('/api/v1/user/auth/login', ['email' => 'sub@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.roles', ['Subscriber'])
            ->json('token');

        $this->forgetGuards()->withToken($token)->postJson('/api/v1/user/auth/logout')->assertNoContent();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_banned_user_cannot_log_in(): void
    {
        User::factory()->banned()->withRole(UserRole::Customer)->create(['email' => 'banned@example.com']);

        $this->postJson('/api/v1/user/auth/login', ['email' => 'banned@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'This account is not active.']);
    }

    public function test_user_can_update_their_profile(): void
    {
        $user = $this->createUser();

        $this->withToken($this->userToken($user))
            ->putJson('/api/v1/user/profile', ['name' => 'Updated Name', 'email' => $user->email])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Name');

        $this->assertSame('Updated Name', $user->fresh()->name);
    }
}
