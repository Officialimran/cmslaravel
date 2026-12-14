<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Enums\BlogStatus;
use App\Models\Admin;
use App\Models\Blog;
use App\Models\BlogCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlogManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Blog $blog, array $overrides = []): array
    {
        return [
            'title' => $blog->title,
            'slug' => $blog->slug,
            'content' => $blog->content,
            'status' => $blog->status->value,
            ...$overrides,
        ];
    }

    public function test_blog_can_be_created_with_every_field_images_and_multiple_categories(): void
    {
        $editor = $this->createAdmin(AdminRole::Editor);
        $categories = BlogCategory::factory(2)->create();

        $response = $this->asAdmin($editor)
            ->post('/api/v1/admin/blogs', [
                'title' => 'Launch Day',
                'subheading' => 'Everything that shipped',
                'excerpt' => 'A short summary.',
                'content' => '<p>Hello</p>',
                'published_at' => '2026-11-20 09:00:00',
                'is_featured' => '1',
                'is_trending' => '0',
                'is_home' => '1',
                'status' => 'active',
                'category_ids' => $categories->modelKeys(),
                'thumbnail' => UploadedFile::fake()->image('thumb.jpg', 600, 400),
                'cover' => UploadedFile::fake()->image('cover.png', 1600, 600),
            ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.slug', 'launch-day')
            ->assertJsonPath('data.subheading', 'Everything that shipped')
            ->assertJsonPath('data.content', '<p>Hello</p>')
            ->assertJsonPath('data.is_featured', true)
            ->assertJsonPath('data.is_trending', false)
            ->assertJsonPath('data.is_home', true)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.author.id', $editor->id)
            ->assertJsonPath('data.author.name', $editor->name)
            ->assertJsonMissingPath('data.category_ids')
            ->assertJsonPath('data.categories.*.id', $categories->modelKeys())
            ->assertJsonCount(2, 'data.categories');

        $blog = Blog::where('slug', 'launch-day')->firstOrFail();
        $this->assertSame('2026-11-20 09:00:00', $blog->published_at->toDateTimeString());
        $this->assertStringStartsWith('blogs/thumbnails/', $blog->thumbnail_path);
        $this->assertStringStartsWith('blogs/covers/', $blog->cover_path);
        Storage::disk('public')->assertExists([$blog->thumbnail_path, $blog->cover_path]);
        $response->assertJsonPath('data.thumbnail_url', Storage::disk('public')->url($blog->thumbnail_path))
            ->assertJsonPath('data.cover_url', Storage::disk('public')->url($blog->cover_path));
    }

    public function test_minimal_blog_defaults_its_flags_to_false_and_has_no_publish_date_while_inactive(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->postJson('/api/v1/admin/blogs', ['title' => 'Draft Idea', 'content' => 'Body', 'status' => 'inactive'])
            ->assertCreated()
            ->assertJsonPath('data.is_featured', false)
            ->assertJsonPath('data.is_trending', false)
            ->assertJsonPath('data.is_home', false)
            ->assertJsonPath('data.published_at', null)
            ->assertJsonPath('data.categories', []);
    }

    public function test_validation_rejects_bad_input(): void
    {
        Blog::factory()->create(['slug' => 'taken']);

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->post('/api/v1/admin/blogs', [
                'title' => 'Taken',
                'content' => '<p></p><p>&nbsp;</p>',
                'status' => 'draft',
                'published_at' => 'not-a-date',
                'is_featured' => 'maybe',
                'category_ids' => [999999],
                'thumbnail' => UploadedFile::fake()->create('script.svg', 10, 'image/svg+xml'),
                'cover' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'slug', 'status', 'published_at', 'is_featured', 'category_ids.0', 'thumbnail', 'cover',
                'content' => 'The blog content cannot be empty.',
            ]);

        $this->assertSame(1, Blog::count());
    }

    public function test_the_same_category_cannot_be_assigned_twice(): void
    {
        $category = BlogCategory::factory()->create();
        $blog = Blog::factory()->hasAttached($category, [], 'categories')->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->putJson("/api/v1/admin/blogs/{$blog->id}", $this->payload($blog, ['category_ids' => [$category->id, $category->id]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_ids.0');

        $this->assertSame(1, $blog->categories()->count());

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('blog_category_blog')->insert(['blog_id' => $blog->id, 'blog_category_id' => $category->id]);
    }

    public function test_updating_a_blog_replaces_clears_or_keeps_its_categories(): void
    {
        [$first, $second, $third] = BlogCategory::factory(3)->create();
        $blog = Blog::factory()->hasAttached([$first, $second], [], 'categories')->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->putJson("/api/v1/admin/blogs/{$blog->id}", $this->payload($blog, ['category_ids' => [$second->id, $third->id]]))
            ->assertOk()
            ->assertJsonCount(2, 'data.categories');
        $this->assertEqualsCanonicalizing([$second->id, $third->id], $blog->categories()->pluck('blog_categories.id')->all());

        $this->putJson("/api/v1/admin/blogs/{$blog->id}", $this->payload($blog))->assertOk();
        $this->assertSame(2, $blog->categories()->count());

        $this->putJson("/api/v1/admin/blogs/{$blog->id}", $this->payload($blog, ['category_ids' => null]))
            ->assertOk()
            ->assertJsonPath('data.categories', []);
        $this->assertSame(0, $blog->categories()->count());
    }

    public function test_a_failed_category_sync_rolls_back_the_blog_and_its_uploads(): void
    {
        $category = BlogCategory::factory()->create();
        $blog = Blog::factory()->create(['title' => 'Original Title']);

        // The category disappears between validation and the write: the pivot insert violates its foreign key.
        Blog::saved(fn () => BlogCategory::query()->whereKey($category->id)->delete());

        $this->withoutExceptionHandling();

        try {
            $this->asAdmin($this->createAdmin())
                ->post("/api/v1/admin/blogs/{$blog->id}", [
                    '_method' => 'PUT',
                    ...$this->payload($blog, ['title' => 'Changed Title', 'category_ids' => [$category->id]]),
                    'thumbnail' => UploadedFile::fake()->image('thumb.jpg'),
                ], ['Accept' => 'application/json']);

            $this->fail('The update should have failed.');
        } catch (QueryException) {
            // expected
        }

        $this->assertSame('Original Title', $blog->fresh()->title);
        $this->assertNull($blog->fresh()->thumbnail_path);
        $this->assertSame([], Storage::disk('public')->allFiles('blogs'));
    }

    public function test_activating_sets_the_publish_date_once_and_keeps_it_afterwards(): void
    {
        $blog = Blog::factory()->create();
        $admin = $this->createAdmin(AdminRole::Editor);

        $this->asAdmin($admin)
            ->putJson("/api/v1/admin/blogs/{$blog->id}", $this->payload($blog, ['status' => 'active']))
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $blog->refresh();
        $this->assertSame(BlogStatus::Active, $blog->status);
        $this->assertNotNull($blog->published_at);

        $blog->forceFill(['published_at' => '2026-01-05 10:00:00'])->save();

        $this->putJson("/api/v1/admin/blogs/{$blog->id}", $this->payload($blog, ['status' => 'active']))->assertOk();
        $this->assertSame('2026-01-05 10:00:00', $blog->fresh()->published_at->toDateTimeString());
    }

    public function test_images_can_be_replaced_and_removed(): void
    {
        $blog = Blog::factory()->create();
        $blog->forceFill([
            'thumbnail_path' => UploadedFile::fake()->image('old.jpg')->store('blogs/thumbnails', 'public'),
            'cover_path' => UploadedFile::fake()->image('cover.jpg', 1200, 500)->store('blogs/covers', 'public'),
        ])->save();
        [$oldThumbnail, $oldCover] = [$blog->thumbnail_path, $blog->cover_path];

        $this->asAdmin($this->createAdmin())
            ->post("/api/v1/admin/blogs/{$blog->id}", [
                '_method' => 'PUT',
                ...$this->payload($blog),
                'thumbnail' => UploadedFile::fake()->image('new.webp', 400, 400),
                'remove_cover' => '1',
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.cover_url', null);

        $blog->refresh();
        $this->assertNotSame($oldThumbnail, $blog->thumbnail_path);
        $this->assertNull($blog->cover_path);
        Storage::disk('public')->assertMissing([$oldThumbnail, $oldCover]);
        Storage::disk('public')->assertExists($blog->thumbnail_path);
    }

    public function test_content_html_is_sanitized_before_it_is_stored(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/blogs', [
                'title' => 'Sanitized',
                'status' => 'inactive',
                'content' => '<h2>Title</h2><p onclick="steal()">Text</p><script>alert(1)</script><a href="javascript:alert(1)">bad</a>',
            ])
            ->assertCreated();

        $content = Blog::where('slug', 'sanitized')->value('content');

        $this->assertStringContainsString('<h2>Title</h2>', $content);
        $this->assertStringNotContainsString('<script', $content);
        $this->assertStringNotContainsString('onclick', $content);
        $this->assertStringNotContainsString('javascript:', $content);
    }

    public function test_blogs_can_be_filtered(): void
    {
        [$news, $guides] = BlogCategory::factory(2)->create();
        $featured = Blog::factory()->published()->featured()->hasAttached($news, [], 'categories')->create(['title' => 'Alpha release', 'published_at' => '2026-10-10 12:00:00']);
        $trending = Blog::factory()->published()->trending()->hasAttached([$news, $guides], [], 'categories')->create(['title' => 'Beta guide', 'published_at' => '2026-11-15 12:00:00']);
        $home = Blog::factory()->onHome()->create(['title' => 'Gamma draft']);
        $admin = $this->createAdmin(AdminRole::Editor);

        $ids = fn (string $query): array => $this->asAdmin($admin)
            ->getJson("/api/v1/admin/blogs?{$query}")
            ->assertOk()
            ->json('data.*.id');

        $this->assertEqualsCanonicalizing([$featured->id, $trending->id, $home->id], $ids(''));
        $this->assertSame([$trending->id], $ids('search=guide'));
        $this->assertSame([$home->id], $ids('status=inactive'));
        $this->assertEqualsCanonicalizing([$featured->id, $trending->id], $ids("category_id={$news->id}"));
        $this->assertSame([$trending->id], $ids("category={$guides->slug}"));
        $this->assertSame([$featured->id], $ids('is_featured=1'));
        $this->assertEqualsCanonicalizing([$trending->id, $home->id], $ids('is_featured=0'));
        $this->assertSame([$trending->id], $ids('is_trending=true'));
        $this->assertSame([$home->id], $ids('is_home=1'));
        $this->assertSame([$trending->id], $ids('published_from=2026-11-01'));
        $this->assertSame([$featured->id], $ids('published_to=2026-10-10'));
        $this->assertSame([$featured->id], $ids('published_from=2026-10-10&published_to=2026-10-10'));
        $this->assertSame([], $ids("category_id={$guides->id}&is_featured=1"));
        $this->assertCount(3, $ids('status=bogus&is_featured=&published_from=nonsense&search[]=x'));
    }

    public function test_blogs_can_be_sorted_and_paginated_without_the_content(): void
    {
        $b = Blog::factory()->create(['title' => 'Bravo', 'published_at' => '2026-03-01 00:00:00']);
        $a = Blog::factory()->create(['title' => 'Alpha', 'published_at' => '2026-01-01 00:00:00']);
        $c = Blog::factory()->create(['title' => 'Charlie', 'published_at' => '2026-02-01 00:00:00']);
        $admin = $this->createAdmin(AdminRole::Editor);

        $ids = fn (string $query): array => $this->asAdmin($admin)->getJson("/api/v1/admin/blogs?{$query}")->assertOk()->json('data.*.id');

        $this->assertSame([$c->id, $a->id, $b->id], $ids(''));
        $this->assertSame([$a->id, $b->id, $c->id], $ids('sort=title'));
        $this->assertSame([$c->id, $b->id, $a->id], $ids('sort=-title'));
        $this->assertSame([$b->id, $c->id, $a->id], $ids('sort=-published_at'));
        $this->assertSame([$c->id, $a->id, $b->id], $ids('sort=password'));

        $this->getJson('/api/v1/admin/blogs?sort=title&per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c->id)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonMissingPath('data.0.content');
    }

    public function test_listing_does_not_run_a_query_per_blog(): void
    {
        $categories = BlogCategory::factory(3)->create();
        Blog::factory(6)->hasAttached($categories, [], 'categories')->create();
        $admin = $this->createAdmin(AdminRole::Editor);
        $token = $this->adminToken($admin);

        DB::enableQueryLog();
        $this->withToken($token)->getJson('/api/v1/admin/blogs')->assertOk()->assertJsonCount(6, 'data');
        $blogQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'blog'));
        DB::disableQueryLog();

        // count + page of blogs + categories + (authors hit the admins table)
        $this->assertCount(3, $blogQueries);
    }

    public function test_show_returns_the_blog_and_delete_soft_deletes_it(): void
    {
        $category = BlogCategory::factory()->create();
        $blog = Blog::factory()->hasAttached($category, [], 'categories')->create();
        $manager = $this->createAdmin(AdminRole::Manager);

        $this->asAdmin($manager)
            ->getJson("/api/v1/admin/blogs/{$blog->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $blog->id)
            ->assertJsonPath('data.content', $blog->content)
            ->assertJsonPath('data.categories.0.id', $category->id);

        $this->deleteJson("/api/v1/admin/blogs/{$blog->id}")->assertNoContent();

        $this->assertSoftDeleted($blog);
        $this->getJson("/api/v1/admin/blogs/{$blog->id}")->assertNotFound();
        $this->assertDatabaseHas('blog_categories', ['id' => $category->id]);
    }

    public function test_permissions_are_enforced(): void
    {
        $blog = Blog::factory()->create();

        $this->getJson('/api/v1/admin/blogs')->assertUnauthorized();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->deleteJson("/api/v1/admin/blogs/{$blog->id}")
            ->assertForbidden();

        $this->forgetGuards()->asAdmin(Admin::factory()->create());
        $this->getJson('/api/v1/admin/blogs')->assertForbidden();
        $this->postJson('/api/v1/admin/blogs', ['title' => 'Nope', 'content' => 'Body', 'status' => 'inactive'])->assertForbidden();
    }

    public function test_blog_authors_can_upload_inline_content_images(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->post('/api/v1/admin/media/images', ['image' => UploadedFile::fake()->image('inline.png', 800, 600)], ['Accept' => 'application/json'])
            ->assertCreated();
    }

    public function test_public_endpoints_only_expose_published_blogs_and_active_categories(): void
    {
        $active = BlogCategory::factory()->create();
        $hidden = BlogCategory::factory()->inactive()->create();
        $published = Blog::factory()->published()->onHome()->hasAttached([$active, $hidden], [], 'categories')->create();
        $other = Blog::factory()->published()->create(['published_at' => now()->subWeek()]);
        $scheduled = Blog::factory()->create(['status' => BlogStatus::Active, 'published_at' => now()->addDay()]);
        $inactive = Blog::factory()->create();

        $this->getJson('/api/v1/blogs')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.1.id', $other->id)
            ->assertJsonCount(1, 'data.0.categories')
            ->assertJsonPath('data.0.categories.0.id', $active->id)
            ->assertJsonMissingPath('data.0.content');

        $this->getJson('/api/v1/blogs?is_home=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $published->id);
        $this->getJson("/api/v1/blogs?category={$active->slug}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/blogs?status=inactive')->assertOk()->assertJsonCount(2, 'data');

        $this->getJson("/api/v1/blogs/{$published->slug}")->assertOk()->assertJsonPath('data.content', $published->content);
        $this->getJson("/api/v1/blogs/{$scheduled->slug}")->assertNotFound();
        $this->getJson("/api/v1/blogs/{$inactive->slug}")->assertNotFound();
    }
}
