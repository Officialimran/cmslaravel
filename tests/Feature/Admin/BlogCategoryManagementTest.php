<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Blog;
use App\Models\BlogCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlogCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_manager_can_create_a_category_with_an_image_and_a_generated_slug(): void
    {
        $response = $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->post('/api/v1/admin/blog-categories', [
                'name' => 'Product News',
                'description' => 'Releases and announcements.',
                'status' => 'active',
                'image' => UploadedFile::fake()->image('news.jpg', 600, 400),
            ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.slug', 'product-news')
            ->assertJsonPath('data.status', 'active');

        $category = BlogCategory::where('slug', 'product-news')->firstOrFail();
        $this->assertStringStartsWith('blog-categories/', $category->image_path);
        Storage::disk('public')->assertExists($category->image_path);
        $response->assertJsonPath('data.image_url', Storage::disk('public')->url($category->image_path));
    }

    public function test_slug_must_be_unique_but_a_category_may_keep_its_own(): void
    {
        $existing = BlogCategory::factory()->create(['slug' => 'taken']);
        $other = BlogCategory::factory()->create();
        $admin = $this->createAdmin(AdminRole::Manager);

        $this->asAdmin($admin)
            ->postJson('/api/v1/admin/blog-categories', ['name' => 'Taken', 'status' => 'active'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');

        $this->putJson("/api/v1/admin/blog-categories/{$other->id}", ['name' => 'Other', 'slug' => 'taken', 'status' => 'active'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');

        $this->putJson("/api/v1/admin/blog-categories/{$existing->id}", ['name' => 'Renamed', 'slug' => 'taken', 'status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_name_and_a_valid_status_are_required(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->postJson('/api/v1/admin/blog-categories', ['status' => 'archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'slug', 'status']);
    }

    public function test_replacing_or_removing_the_image_deletes_the_previous_file(): void
    {
        $category = BlogCategory::factory()->create();
        $category->forceFill(['image_path' => UploadedFile::fake()->image('old.jpg')->store('blog-categories', 'public')])->save();
        $oldPath = $category->image_path;
        $payload = ['_method' => 'PUT', 'name' => $category->name, 'slug' => $category->slug, 'status' => 'active'];

        $this->asAdmin($this->createAdmin())
            ->post("/api/v1/admin/blog-categories/{$category->id}", [...$payload, 'image' => UploadedFile::fake()->image('new.png')], ['Accept' => 'application/json'])
            ->assertOk();

        $newPath = $category->fresh()->image_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);

        $this->post("/api/v1/admin/blog-categories/{$category->id}", [...$payload, 'remove_image' => '1'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.image_url', null);

        Storage::disk('public')->assertMissing($newPath);
    }

    public function test_categories_can_be_searched_filtered_paginated_or_listed_in_full(): void
    {
        BlogCategory::factory()->create(['name' => 'Laravel Tips', 'slug' => 'laravel-tips']);
        BlogCategory::factory()->inactive()->create(['name' => 'Laravel Archive', 'slug' => 'laravel-archive']);
        BlogCategory::factory()->create(['name' => 'Design', 'slug' => 'design']);
        $admin = $this->createAdmin(AdminRole::Editor);

        $this->asAdmin($admin)
            ->getJson('/api/v1/admin/blog-categories?search=laravel')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/admin/blog-categories?search=laravel&status=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'laravel-archive');

        $this->getJson('/api/v1/admin/blog-categories?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/api/v1/admin/blog-categories?all=1&per_page=1')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonMissingPath('meta');
    }

    public function test_show_returns_the_category_with_its_blog_count(): void
    {
        $category = BlogCategory::factory()->hasAttached(Blog::factory(2))->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->getJson("/api/v1/admin/blog-categories/{$category->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.blogs_count', 2);
    }

    public function test_deleting_a_category_detaches_it_from_blogs_and_removes_its_image(): void
    {
        $category = BlogCategory::factory()->create();
        $category->forceFill(['image_path' => UploadedFile::fake()->image('c.jpg')->store('blog-categories', 'public')])->save();
        $blog = Blog::factory()->hasAttached($category, [], 'categories')->create();

        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->deleteJson("/api/v1/admin/blog-categories/{$category->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('blog_categories', ['id' => $category->id]);
        $this->assertDatabaseMissing('blog_category_blog', ['blog_category_id' => $category->id]);
        $this->assertDatabaseHas('blogs', ['id' => $blog->id]);
        Storage::disk('public')->assertMissing($category->image_path);
    }

    public function test_permissions_are_enforced(): void
    {
        $category = BlogCategory::factory()->create();

        $this->getJson('/api/v1/admin/blog-categories')->assertUnauthorized();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->postJson('/api/v1/admin/blog-categories', ['name' => 'Nope', 'status' => 'active'])
            ->assertForbidden();
        $this->deleteJson("/api/v1/admin/blog-categories/{$category->id}")->assertForbidden();

        $this->forgetGuards()
            ->asAdmin(Admin::factory()->create())
            ->getJson('/api/v1/admin/blog-categories')
            ->assertForbidden();
    }

    public function test_public_endpoint_lists_only_active_categories_with_published_blog_counts(): void
    {
        $active = BlogCategory::factory()->create(['name' => 'Active One']);
        $inactive = BlogCategory::factory()->inactive()->create();
        Blog::factory()->published()->hasAttached($active, [], 'categories')->create();
        Blog::factory()->hasAttached($active, [], 'categories')->create();

        $this->getJson('/api/v1/blog-categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.blogs_count', 1);

        $this->getJson("/api/v1/blog-categories/{$active->slug}")->assertOk()->assertJsonPath('data.id', $active->id);
        $this->getJson("/api/v1/blog-categories/{$inactive->slug}")->assertNotFound();
    }
}
