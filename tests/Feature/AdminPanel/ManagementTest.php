<?php

namespace Tests\Feature\AdminPanel;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Post;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Management pages of the Inertia admin panel, exercised through the session guard.
 */
class ManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_admins_page_is_paginated_and_filterable(): void
    {
        $actor = $this->createAdmin();
        $this->createAdmin(AdminRole::Editor, ['name' => 'Findable Person']);

        $this->actingAs($actor, Admin::WEB_GUARD)
            ->get('/admin/admins?search=Findable')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admins/Index')
                ->has('admins.data', 1)
                ->where('admins.data.0.name', 'Findable Person')
                ->where('admins.meta.total', 1)
                ->where('filters.search', 'Findable'));
    }

    public function test_unknown_role_filter_does_not_error(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->get('/admin/admins?role=Nonexistent')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('admins.data', 0));
    }

    public function test_super_admin_can_create_an_admin_from_the_panel(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->from('/admin/admins')
            ->post('/admin/admins', [
                'name' => 'New Manager',
                'email' => 'manager@example.com',
                'password' => 'Secret123',
                'password_confirmation' => 'Secret123',
                'roles' => ['Manager'],
            ])
            ->assertRedirect('/admin/admins')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Admin created.']);

        $this->assertTrue(Admin::where('email', 'manager@example.com')->firstOrFail()->hasRole('Manager'));
    }

    public function test_validation_errors_are_returned_to_the_form(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->from('/admin/admins')
            ->post('/admin/admins', ['email' => 'not-an-email'])
            ->assertRedirect('/admin/admins')
            ->assertSessionHasErrors(['name', 'email', 'password']);
    }

    public function test_role_form_lists_permissions_for_the_roles_guard(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->get('/admin/roles/create?guard=user')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Roles/Form')
                ->where('guard', 'user')
                ->where('role', null)
                ->has('permissions', 7)
                ->where('permissions.0.guard_name', 'user'));
    }

    public function test_role_can_be_created_from_the_panel(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->post('/admin/roles', ['name' => 'Moderator', 'guard_name' => 'admin', 'permissions' => ['posts.view']])
            ->assertRedirect('/admin/roles?guard=admin');

        $this->assertDatabaseHas('roles', ['name' => 'Moderator', 'guard_name' => 'admin']);
    }

    public function test_post_can_be_created_with_images_and_updated_via_method_spoofing(): void
    {
        Storage::fake('public');
        $editor = $this->createAdmin(AdminRole::Editor);

        $this->actingAs($editor, Admin::WEB_GUARD)
            ->post('/admin/posts', [
                'title' => 'Panel Post',
                'body' => '<p>Hello <script>alert(1)</script></p>',
                'status' => 'inactive',
                'thumbnail' => UploadedFile::fake()->image('thumb.jpg', 600, 400),
            ])
            ->assertRedirect('/admin/posts')
            ->assertSessionHasNoErrors();

        $post = Post::where('slug', 'panel-post')->firstOrFail();
        $this->assertSame('<p>Hello </p>', $post->body);
        $this->assertTrue($post->author->is($editor));
        Storage::disk('public')->assertExists($post->thumbnail_path);

        $this->post("/admin/posts/{$post->id}", [
            '_method' => 'put',
            'title' => 'Panel Post Updated',
            'slug' => 'panel-post',
            'body' => '<p>Updated</p>',
            'status' => 'inactive',
            'remove_thumbnail' => '1',
        ])->assertRedirect('/admin/posts');

        $post->refresh();
        $this->assertSame('Panel Post Updated', $post->title);
        $this->assertNull($post->thumbnail_path);
    }

    public function test_post_edit_page_includes_the_body_and_image_urls(): void
    {
        $post = Post::factory()->create();

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->get("/admin/posts/{$post->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Posts/Form')
                ->where('post.id', $post->id)
                ->where('post.body', $post->body)
                ->has('post.thumbnail_url')
                ->has('categories'));
    }

    public function test_editor_content_image_upload_works_with_the_session(): void
    {
        Storage::fake('public');

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->post('/admin/media/images', ['image' => UploadedFile::fake()->image('inline.png')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['url', 'path']]);
    }
}
