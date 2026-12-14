<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_super_admin_can_create_an_admin_with_a_role(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/admins', [
                'name' => 'New Manager',
                'email' => 'manager@example.com',
                'password' => 'Secret123',
                'password_confirmation' => 'Secret123',
                'roles' => ['Manager'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.roles', ['Manager']);

        $this->assertTrue(Admin::where('email', 'manager@example.com')->firstOrFail()->hasRole('Manager'));
    }

    public function test_admin_list_requires_the_admins_view_permission(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->getJson('/api/v1/admin/admins')
            ->assertForbidden();
    }

    public function test_admin_list_is_paginated_and_searchable(): void
    {
        $actor = $this->createAdmin(AdminRole::Manager);
        $this->createAdmin(AdminRole::Editor, ['name' => 'Findable Person']);

        $this->asAdmin($actor)
            ->getJson('/api/v1/admin/admins?search=Findable')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Findable Person')
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'total']]);
    }

    public function test_role_validation_only_accepts_admin_guard_roles(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/admins', [
                'name' => 'Mixed',
                'email' => 'mixed@example.com',
                'password' => 'Secret123',
                'password_confirmation' => 'Secret123',
                'roles' => ['Customer'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('roles.0');
    }

    public function test_non_super_admin_cannot_assign_the_super_admin_role(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Admin))
            ->postJson('/api/v1/admin/admins', [
                'name' => 'Escalated',
                'email' => 'escalated@example.com',
                'password' => 'Secret123',
                'password_confirmation' => 'Secret123',
                'roles' => ['Super Admin'],
            ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only a Super Admin can assign the Super Admin role.');

        $this->assertDatabaseMissing('admins', ['email' => 'escalated@example.com']);
    }

    public function test_non_super_admin_cannot_modify_a_super_admin(): void
    {
        $superAdmin = $this->createAdmin();

        $this->asAdmin($this->createAdmin(AdminRole::Admin))
            ->putJson("/api/v1/admin/admins/{$superAdmin->id}", [
                'name' => 'Hijacked',
                'email' => $superAdmin->email,
                'is_active' => false,
            ])
            ->assertForbidden();

        $this->assertTrue($superAdmin->fresh()->is_active);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $admin = $this->createAdmin();

        $this->asAdmin($admin)
            ->deleteJson("/api/v1/admin/admins/{$admin->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot delete your own account.');

        $this->assertNotSoftDeleted($admin);
    }

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $admin = $this->createAdmin();

        $this->asAdmin($admin)
            ->putJson("/api/v1/admin/admins/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'is_active' => false])
            ->assertForbidden();
    }

    public function test_deactivating_an_admin_revokes_their_tokens(): void
    {
        $target = $this->createAdmin(AdminRole::Editor);
        $this->adminToken($target);

        $this->asAdmin($this->createAdmin())
            ->putJson("/api/v1/admin/admins/{$target->id}", ['name' => $target->name, 'email' => $target->email, 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $target->tokens()->count());
    }

    public function test_super_admin_can_delete_another_admin(): void
    {
        $target = $this->createAdmin(AdminRole::Editor);

        $this->asAdmin($this->createAdmin())
            ->deleteJson("/api/v1/admin/admins/{$target->id}")
            ->assertNoContent();

        $this->assertSoftDeleted($target);
    }
}
