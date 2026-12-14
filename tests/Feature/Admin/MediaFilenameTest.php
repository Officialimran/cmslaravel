<?php

namespace Tests\Feature\Admin;

use App\Models\BlogCategory;
use App\Models\Post;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uploaded images keep their original filename in the stored path and URL.
 */
class MediaFilenameTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function createCategory(string $name, UploadedFile $image): BlogCategory
    {
        $this->asAdmin($this->createAdmin())
            ->post('/api/v1/admin/blog-categories', ['name' => $name, 'status' => 'active', 'image' => $image], ['Accept' => 'application/json'])
            ->assertCreated();
        $this->forgetGuards();

        return BlogCategory::where('name', $name)->firstOrFail();
    }

    public function test_the_original_filename_is_used_for_the_stored_file_and_its_url(): void
    {
        $response = $this->asAdmin($this->createAdmin())
            ->post('/api/v1/admin/blog-categories', [
                'name' => 'London',
                'status' => 'active',
                'image' => UploadedFile::fake()->image('london.jpg'),
            ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.image_url', Storage::disk('public')->url('blog-categories/london.jpg'));
        Storage::disk('public')->assertExists('blog-categories/london.jpg');
    }

    public function test_filenames_are_made_url_safe_and_the_extension_is_lowercased(): void
    {
        $category = $this->createCategory('Silo', UploadedFile::fake()->image('Image Silo London.JPG'));

        $this->assertSame('blog-categories/image-silo-london.jpg', $category->image_path);
    }

    public function test_a_second_upload_with_the_same_name_does_not_overwrite_the_first(): void
    {
        $first = $this->createCategory('First', UploadedFile::fake()->image('london.jpg'));
        $second = $this->createCategory('Second', UploadedFile::fake()->image('london.jpg'));

        $this->assertSame('blog-categories/london.jpg', $first->image_path);
        $this->assertSame('blog-categories/london-2.jpg', $second->image_path);
        Storage::disk('public')->assertExists([$first->image_path, $second->image_path]);
    }

    public function test_replacing_an_image_with_a_file_of_the_same_name_keeps_the_new_file(): void
    {
        $category = $this->createCategory('Replace', UploadedFile::fake()->image('london.jpg'));

        $this->asAdmin($this->createAdmin())
            ->post("/api/v1/admin/blog-categories/{$category->id}", [
                '_method' => 'PUT',
                'name' => 'Replace',
                'slug' => $category->slug,
                'status' => 'active',
                'image' => UploadedFile::fake()->image('london.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $category->refresh();
        $this->assertSame('blog-categories/london-2.jpg', $category->image_path);
        Storage::disk('public')->assertExists($category->image_path);
        Storage::disk('public')->assertMissing('blog-categories/london.jpg');
    }

    public function test_post_images_and_editor_images_also_keep_their_filenames(): void
    {
        $this->asAdmin($this->createAdmin())
            ->post('/api/v1/admin/posts', [
                'title' => 'Named Images',
                'body' => '<p>Body</p>',
                'status' => 'inactive',
                'thumbnail' => UploadedFile::fake()->image('team-photo.png', 600, 400),
                'cover_image' => UploadedFile::fake()->image('Office Banner.webp', 1600, 600),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $post = Post::where('slug', 'named-images')->firstOrFail();
        $this->assertSame('posts/thumbnails/team-photo.png', $post->thumbnail_path);
        $this->assertSame('posts/covers/office-banner.webp', $post->cover_image_path);

        $this->post('/api/v1/admin/media/images', ['image' => UploadedFile::fake()->image('diagram.png')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.path', 'posts/content/'.now()->format('Y/m').'/diagram.png');
    }

    public function test_a_filename_without_usable_characters_falls_back_to_a_generic_name(): void
    {
        $category = $this->createCategory('Symbols', UploadedFile::fake()->image('###.png'));

        $this->assertSame('blog-categories/image.png', $category->image_path);
    }
}
