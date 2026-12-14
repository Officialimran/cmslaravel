<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_roles_can_be_listed_per_guard(): void
    {
        $this->asAdmin($this->createAdmin())
            ->getJson('/api/v1/admin/roles?guard=user')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Customer')
            ->assertJsonPath('data.0.is_system', true);
    }

    public function test_super_admin_can_create_a_role_with_permissions(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/roles', [
                'name' => 'Moderator',
                'guard_name' => 'admin',
                'permissions' => ['posts.view', 'posts.update'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.permissions', ['posts.view', 'posts.update']);

        $this->assertTrue(Role::findByName('Moderator', 'admin')->hasPermissionTo('posts.update'));
    }

    public function test_permissions_from_another_guard_are_rejected(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/roles', [
                'name' => 'Broken',
                'guard_name' => 'admin',
                'permissions' => ['content.premium'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permissions.0');
    }

    public function test_system_roles_cannot_be_deleted(): void
    {
        $editor = Role::findByName(AdminRole::Editor->value, 'admin');

        $this->asAdmin($this->createAdmin())
            ->deleteJson("/api/v1/admin/roles/{$editor->id}")
            ->assertForbidden();

        $this->assertModelExists($editor);
    }

    public function test_system_roles_cannot_be_renamed(): void
    {
        $editor = Role::findByName(AdminRole::Editor->value, 'admin');

        $this->asAdmin($this->createAdmin())
            ->putJson("/api/v1/admin/roles/{$editor->id}", ['name' => 'Writer'])
            ->assertForbidden();
    }

    public function test_the_super_admin_role_cannot_be_modified(): void
    {
        $role = Role::findByName(AdminRole::SuperAdmin->value, 'admin');

        $this->asAdmin($this->createAdmin())
            ->putJson("/api/v1/admin/roles/{$role->id}", ['name' => 'Super Admin', 'permissions' => []])
            ->assertForbidden();
    }

    public function test_admin_cannot_grant_permissions_they_do_not_hold(): void
    {
        $editor = Role::findByName(AdminRole::Editor->value, 'admin');

        $this->asAdmin($this->createAdmin(AdminRole::Admin))
            ->putJson("/api/v1/admin/roles/{$editor->id}", [
                'name' => 'Editor',
                'permissions' => ['posts.view', 'permissions.create'],
            ])
            ->assertForbidden();

        $this->assertFalse($editor->fresh()->hasPermissionTo('permissions.create'));
    }

    public function test_custom_role_can_be_deleted(): void
    {
        $role = Role::create(['name' => 'Temporary', 'guard_name' => 'admin']);

        $this->asAdmin($this->createAdmin())
            ->deleteJson("/api/v1/admin/roles/{$role->id}")
            ->assertNoContent();

        $this->assertModelMissing($role);
    }

    public function test_built_in_permissions_cannot_be_deleted_but_custom_ones_can(): void
    {
        $builtIn = Permission::findByName('posts.view', 'admin');
        $custom = Permission::create(['name' => 'newsletters.export', 'guard_name' => 'admin']);
        $superAdmin = $this->createAdmin();

        $this->asAdmin($superAdmin)->deleteJson("/api/v1/admin/permissions/{$builtIn->id}")->assertForbidden();
        $this->forgetGuards()->asAdmin($superAdmin)->deleteJson("/api/v1/admin/permissions/{$custom->id}")->assertNoContent();

        $this->assertModelExists($builtIn);
        $this->assertModelMissing($custom);
    }

    public function test_permission_names_must_follow_the_module_action_format(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/permissions', ['name' => 'Do Anything', 'guard_name' => 'admin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'module.action']);
    }
}
