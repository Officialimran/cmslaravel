<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Blog;
use App\Models\Post;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Rich-text body sanitization and post image uploads.
 */
class PostMediaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_post_can_be_created_with_a_thumbnail_and_cover_image(): void
    {
        $response = $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->post('/api/v1/admin/posts', [
                'title' => 'With Images',
                'body' => '<p>Hello</p>',
                'status' => 'inactive',
                'thumbnail' => UploadedFile::fake()->image('thumb.jpg', 600, 400),
                'cover_image' => UploadedFile::fake()->image('cover.png', 1600, 600),
            ], ['Accept' => 'application/json']);

        $response->assertCreated();

        $post = Post::where('slug', 'with-images')->firstOrFail();
        Storage::disk('public')->assertExists($post->thumbnail_path);
        Storage::disk('public')->assertExists($post->cover_image_path);
        $this->assertStringStartsWith('posts/thumbnails/', $post->thumbnail_path);
        $response->assertJsonPath('data.thumbnail_url', Storage::disk('public')->url($post->thumbnail_path))
            ->assertJsonPath('data.cover_image_url', Storage::disk('public')->url($post->cover_image_path));
    }

    public function test_replacing_an_image_deletes_the_previous_file(): void
    {
        $post = Post::factory()->create(['thumbnail_path' => UploadedFile::fake()->image('old.jpg')->store('posts/thumbnails', 'public')]);
        $oldPath = $post->thumbnail_path;

        $this->asAdmin($this->createAdmin())
            ->post("/api/v1/admin/posts/{$post->id}", [
                '_method' => 'PUT',
                'title' => $post->title,
                'slug' => $post->slug,
                'body' => $post->body,
                'status' => 'inactive',
                'thumbnail' => UploadedFile::fake()->image('new.webp', 400, 400),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $post->refresh();
        $this->assertNotSame($oldPath, $post->thumbnail_path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($post->thumbnail_path);
    }

    public function test_an_image_can_be_removed(): void
    {
        $path = UploadedFile::fake()->image('cover.jpg', 1200, 500)->store('posts/covers', 'public');
        $post = Post::factory()->create(['cover_image_path' => $path]);

        $this->asAdmin($this->createAdmin())
            ->post("/api/v1/admin/posts/{$post->id}", [
                '_method' => 'PUT',
                'title' => $post->title,
                'slug' => $post->slug,
                'body' => $post->body,
                'status' => 'inactive',
                'remove_cover_image' => '1',
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.cover_image_url', null);

        $this->assertNull($post->fresh()->cover_image_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_non_image_and_svg_uploads_are_rejected(): void
    {
        $this->asAdmin($this->createAdmin())
            ->post('/api/v1/admin/posts', [
                'title' => 'Bad files',
                'body' => '<p>Body</p>',
                'status' => 'inactive',
                'thumbnail' => UploadedFile::fake()->create('script.svg', 10, 'image/svg+xml'),
                'cover_image' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['thumbnail', 'cover_image']);

        $this->assertDatabaseMissing('posts', ['slug' => 'bad-files']);
    }

    public function test_a_narrow_cover_image_is_accepted(): void
    {
        $this->asAdmin($this->createAdmin())
            ->post('/api/v1/admin/posts', [
                'title' => 'Tiny cover',
                'body' => '<p>Body</p>',
                'status' => 'inactive',
                'cover_image' => UploadedFile::fake()->image('small.jpg', 300, 200),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertNotNull(Post::where('slug', 'tiny-cover')->value('cover_image_path'));
    }

    public function test_a_narrow_blog_cover_is_accepted(): void
    {
        $this->asAdmin($this->createAdmin())
            ->post('/api/v1/admin/blogs', [
                'title' => 'Tiny blog cover',
                'content' => '<p>Body</p>',
                'status' => 'inactive',
                'cover' => UploadedFile::fake()->image('small.jpg', 300, 200),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertNotNull(Blog::where('slug', 'tiny-blog-cover')->value('cover_path'));
    }

    public function test_body_html_is_sanitized_before_it_is_stored(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/posts', [
                'title' => 'Sanitized',
                'status' => 'inactive',
                'body' => '<h2>Title</h2><p onclick="steal()">Text <strong>bold</strong></p>'
                    .'<script>alert(1)</script><a href="javascript:alert(1)">bad</a>'
                    .'<a href="https://example.com">good</a><img src="/storage/a.png" onerror="x()" alt="a">',
            ])
            ->assertCreated();

        $body = Post::where('slug', 'sanitized')->value('body');

        $this->assertStringContainsString('<h2>Title</h2>', $body);
        $this->assertStringContainsString('<strong>bold</strong>', $body);
        $this->assertStringContainsString('href="https://example.com"', $body);
        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $body);
        $this->assertStringContainsString('<img src="/storage/a.png" alt="a" />', $body);
        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('onerror', $body);
        $this->assertStringNotContainsString('javascript:', $body);
    }

    public function test_an_empty_editor_body_is_rejected(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/posts', ['title' => 'Empty', 'status' => 'inactive', 'body' => '<p></p><p>&nbsp;</p>'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body' => 'The post body cannot be empty.']);
    }

    public function test_editor_can_upload_an_inline_content_image(): void
    {
        $response = $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->post('/api/v1/admin/media/images', ['image' => UploadedFile::fake()->image('inline.png', 800, 600)], ['Accept' => 'application/json']);

        $response->assertCreated()->assertJsonStructure(['data' => ['path', 'url']]);
        Storage::disk('public')->assertExists($response->json('data.path'));
        $this->assertStringStartsWith('posts/content/', $response->json('data.path'));
    }

    public function test_content_image_upload_requires_a_post_writing_permission(): void
    {
        $adminWithoutRole = Admin::factory()->create();

        $this->asAdmin($adminWithoutRole)
            ->post('/api/v1/admin/media/images', ['image' => UploadedFile::fake()->image('inline.png')], ['Accept' => 'application/json'])
            ->assertForbidden();
    }
}
