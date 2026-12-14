<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Enums\PostStatus;
use App\Models\Category;
use App\Models\Post;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_editor_can_create_an_inactive_post_and_becomes_its_author(): void
    {
        $editor = $this->createAdmin(AdminRole::Editor);

        $this->asAdmin($editor)
            ->postJson('/api/v1/admin/posts', [
                'title' => 'Hello World',
                'body' => 'Body text',
                'status' => 'inactive',
            ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'hello-world')
            ->assertJsonPath('data.author.id', $editor->id)
            ->assertJsonPath('data.author.name', $editor->name);

        $this->assertDatabaseHas('posts', ['slug' => 'hello-world', 'admin_id' => $editor->id, 'status' => 'inactive']);
    }

    public function test_editor_cannot_activate_a_post(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->postJson('/api/v1/admin/posts', [
                'title' => 'Sneaky',
                'body' => 'Body',
                'status' => 'active',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('posts', ['slug' => 'sneaky']);
    }

    public function test_editor_cannot_delete_posts(): void
    {
        $post = Post::factory()->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->deleteJson("/api/v1/admin/posts/{$post->id}")
            ->assertForbidden();
    }

    public function test_manager_can_activate_a_post_and_publish_date_defaults_to_now(): void
    {
        $post = Post::factory()->create();

        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->putJson("/api/v1/admin/posts/{$post->id}", [
                'title' => $post->title,
                'slug' => $post->slug,
                'body' => $post->body,
                'status' => 'active',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $post->refresh();
        $this->assertSame(PostStatus::Active, $post->status);
        $this->assertNotNull($post->published_at);
    }

    public function test_status_only_accepts_active_or_inactive(): void
    {
        foreach (['draft', 'published', 'archived'] as $removedStatus) {
            $this->asAdmin($this->createAdmin(AdminRole::Manager))
                ->postJson('/api/v1/admin/posts', ['title' => 'Old Status', 'body' => 'Body', 'status' => $removedStatus])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('status');
        }
    }

    public function test_post_can_be_created_with_multiple_categories(): void
    {
        $categories = Category::factory(2)->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->postJson('/api/v1/admin/posts', [
                'title' => 'Categorised',
                'body' => 'Body',
                'status' => 'inactive',
                'category_ids' => $categories->modelKeys(),
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'data.categories')
            ->assertJsonPath('data.categories.*.id', $categories->modelKeys())
            ->assertJsonMissingPath('data.category_ids');

        $post = Post::where('slug', 'categorised')->firstOrFail();
        $this->assertEqualsCanonicalizing($categories->modelKeys(), $post->categories->modelKeys());
    }

    public function test_updating_a_post_replaces_clears_or_keeps_its_categories(): void
    {
        [$first, $second, $third] = Category::factory(3)->create();
        $post = Post::factory()->hasAttached([$first, $second])->create();
        $payload = ['title' => $post->title, 'slug' => $post->slug, 'body' => $post->body, 'status' => 'inactive'];
        $admin = $this->createAdmin(AdminRole::Editor);

        $this->asAdmin($admin)
            ->putJson("/api/v1/admin/posts/{$post->id}", [...$payload, 'category_ids' => [$second->id, $third->id]])
            ->assertOk();
        $this->assertEqualsCanonicalizing([$second->id, $third->id], $post->categories()->pluck('categories.id')->all());

        $this->putJson("/api/v1/admin/posts/{$post->id}", $payload)->assertOk();
        $this->assertSame(2, $post->categories()->count());

        $this->putJson("/api/v1/admin/posts/{$post->id}", [...$payload, 'category_ids' => null])
            ->assertOk()
            ->assertJsonPath('data.categories', []);
        $this->assertSame(0, $post->categories()->count());
    }

    public function test_unknown_categories_are_rejected(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->postJson('/api/v1/admin/posts', ['title' => 'Bad', 'body' => 'Body', 'status' => 'inactive', 'category_ids' => [999999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_ids.0');
    }

    public function test_posts_can_be_filtered_by_any_of_their_categories(): void
    {
        [$first, $second] = Category::factory(2)->create();
        $post = Post::factory()->hasAttached([$first, $second])->create();
        Post::factory()->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->getJson("/api/v1/admin/posts?category_id={$second->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $post->id);
    }

    public function test_public_endpoint_only_lists_active_posts(): void
    {
        $published = Post::factory()->published()->create();
        Post::factory()->create();

        $this->getJson('/api/v1/posts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id);
    }

    public function test_public_endpoint_hides_inactive_posts(): void
    {
        $inactive = Post::factory()->create();

        $this->getJson("/api/v1/posts/{$inactive->slug}")->assertNotFound();
    }
}
