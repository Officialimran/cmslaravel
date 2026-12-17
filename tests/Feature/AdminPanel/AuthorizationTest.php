<?php

namespace Tests\Feature\AdminPanel;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Post;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Permission-based navigation and access control in the Inertia admin panel.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_signed_in_admin_is_shared_as_a_plain_object(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor, ['email' => 'editor@example.com']);

        $this->actingAs($admin, Admin::WEB_GUARD)
            ->get('/admin/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile')
                ->where('auth.admin.id', $admin->id)
                ->where('auth.admin.email', 'editor@example.com')
                ->where('auth.admin.roles', ['Editor'])
                ->missing('auth.admin.data'));
    }

    public function test_navigation_only_contains_sections_the_admin_may_open(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('navigation', 2)
                ->where('navigation.0.items.0.label', 'Dashboard')
                ->where('navigation.0.items.0.active', true)
                ->where('navigation.1.heading', 'Content')
                ->where('navigation.1.items.0.label', 'Posts')
                ->where('navigation.1.items.1.label', 'Categories')
                ->missing('navigation.2')
                ->where('auth.roles', ['Editor'])
                ->where('auth.is_super_admin', false));
    }

    public function test_navigation_lists_services_and_service_categories_after_blog_categories(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get('/admin/service-categories')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('navigation.1.items.3.label', 'Blog Categories')
                ->where('navigation.1.items.4.label', 'Services')
                ->where('navigation.1.items.4.href', route('admin.services.index'))
                ->where('navigation.1.items.4.active', false)
                ->where('navigation.1.items.5.label', 'Service Categories')
                ->where('navigation.1.items.5.href', route('admin.service-categories.index'))
                ->where('navigation.1.items.5.active', true));
    }

    public function test_content_navigation_starts_with_widget_types_and_has_no_pages_or_widget_library(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD)
            ->get('/admin/posts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('navigation.1.heading', 'Content')
                ->where('navigation.1.items.0.label', 'Widgets')
                ->where('navigation.1.items.1.label', 'Posts')
                ->where('navigation.1.items.1.active', true));

        $this->get('/admin/pages')->assertNotFound();
        $this->get('/admin/widgets')->assertNotFound();
    }

    public function test_super_admin_sees_every_navigation_section(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->get('/admin/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('navigation', 9)->where('auth.is_super_admin', true));
    }

    public function test_store_sections_are_collapsible_dropdowns_and_content_is_not(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->get('/admin/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('navigation.1.heading', 'Content')
                ->where('navigation.1.collapsible', false)
                ->where('navigation.1.icon', null)
                ->where('navigation.2.heading', 'Sales Management')
                ->where('navigation.2.collapsible', true)
                ->where('navigation.2.icon', 'banknotes')
                ->where('navigation.3.heading', 'Store Setup')
                ->where('navigation.3.collapsible', true)
                ->where('navigation.4.heading', 'eCommerce')
                ->where('navigation.4.collapsible', true)
                ->where('navigation.5.heading', 'Inventory')
                ->where('navigation.5.collapsible', true)
                ->where('navigation.6.heading', 'Appearance')
                ->where('navigation.6.collapsible', false));
    }

    public function test_dashboard_summary_is_limited_to_permitted_modules(): void
    {
        $post = Post::factory()->create();

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get('/admin/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->has('summary.recent.posts', 1)
                ->where('summary.recent.posts.0.id', $post->id)
                ->has('summary.stats.posts')
                ->has('summary.stats.categories')
                ->missing('summary.stats.admins')
                ->missing('summary.stats.users')
                ->missing('summary.recent.users'));
    }

    public function test_visiting_a_page_without_permission_renders_the_error_page(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get('/admin/admins')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 403)->has('navigation'));
    }

    public function test_unknown_admin_pages_render_the_error_page(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->get('/admin/does-not-exist')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404));
    }

    public function test_forbidden_actions_return_to_the_page_with_an_error_toast(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->from('/admin/posts')
            ->post('/admin/admins', [
                'name' => 'Sneaky',
                'email' => 'sneaky@example.com',
                'password' => 'Secret123',
                'password_confirmation' => 'Secret123',
            ])
            ->assertRedirect('/admin/posts')
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertDatabaseMissing('admins', ['email' => 'sneaky@example.com']);
    }

    public function test_business_rule_violations_are_shown_as_error_toasts(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin, Admin::WEB_GUARD)
            ->from('/admin/admins')
            ->delete("/admin/admins/{$admin->id}")
            ->assertRedirect('/admin/admins')
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'You cannot delete your own account.']);

        $this->assertNotSoftDeleted($admin);
    }

    public function test_non_super_admins_are_not_offered_the_super_admin_role(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Admin), Admin::WEB_GUARD)
            ->get('/admin/admins')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admins/Index')
                ->where('assignableRoles', ['Admin', 'Manager', 'Editor', 'Inventory Manager', 'Order Manager', 'Staff'])
                ->where('roles', ['Super Admin', 'Admin', 'Manager', 'Editor', 'Inventory Manager', 'Order Manager', 'Staff']));
    }
}
