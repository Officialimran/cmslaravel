<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Blog;
use App\Models\MediaFile;
use App\Models\Widget;
use App\Models\WidgetType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Widgets on blogs: added from the blog form, saved through the admin API and returned by the public API.
 */
class BlogWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        WidgetType::factory()->testimonial()->create(['position' => 1]);
        WidgetType::factory()->faq()->create(['position' => 2]);
    }

    public function test_blog_form_offers_the_widget_types_and_saves_widgets(): void
    {
        $photo = MediaFile::factory()->create();

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get('/admin/blogs/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Blogs/Form')->has('widgetTypes', 2)->where('widgetTypes.1.key', 'faq'));

        $this->post('/admin/blogs', [
            'title' => 'Blog with widgets',
            'content' => '<p>Content</p>',
            'status' => 'inactive',
            'widgets' => json_encode([
                ['type' => 'faq', 'title' => 'Questions', 'items' => [['question' => 'Why?', 'answer' => '<p>Because.</p>']]],
                ['type' => 'testimonial', 'image' => $photo->path, 'fields' => ['name' => 'Ada', 'rating' => 4]],
            ]),
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/blogs');

        $blog = Blog::query()->where('slug', 'blog-with-widgets')->sole();

        $this->get("/admin/blogs/{$blog->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('blog.widgets.0.type', 'faq')
                ->where('blog.widgets.0.title', 'Questions')
                ->where('blog.widgets.0.items.0.question', 'Why?')
                ->where('blog.widgets.1.type', 'testimonial')
                ->where('blog.widgets.1.image', $photo->path)
                ->where('blog.widgets.1.fields.name', 'Ada')
                ->where('blog.widgets.1.fields.rating', 4));
    }

    public function test_blog_widgets_are_managed_through_the_admin_api(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Manager));

        $id = $this->postJson('/api/v1/admin/blogs', [
            'title' => 'API blog',
            'content' => '<p>Content</p>',
            'status' => 'inactive',
            'widgets' => [
                ['type' => 'testimonial', 'title' => 'Kind words', 'fields' => ['name' => 'Ada']],
                ['type' => 'faq', 'items' => [['question' => 'How?', 'answer' => '<p>Like this.</p>']]],
            ],
        ])
            ->assertCreated()
            ->assertJsonCount(2, 'data.widgets')
            ->assertJsonPath('data.widgets.0.fields.rating', 5)
            ->assertJsonMissingPath('data.widgets.0.items')
            ->assertJsonMissingPath('data.widgets.0.image')
            ->assertJsonMissingPath('data.category_ids')
            ->assertJsonCount(1, 'data.widgets.1.items')
            ->json('data.id');

        $blog = Blog::query()->findOrFail($id);
        [$testimonial, $faq] = $blog->widgets()->get()->all();

        $this->putJson("/api/v1/admin/blogs/{$blog->id}", [
            'title' => 'API blog',
            'content' => '<p>Content</p>',
            'status' => 'inactive',
            'widgets' => [['id' => $faq->id, 'type' => 'faq', 'title' => 'FAQ', 'items' => $faq->items]],
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data.widgets')
            ->assertJsonPath('data.widgets.0.id', $faq->id)
            ->assertJsonPath('data.widgets.0.title', 'FAQ');

        $this->assertModelMissing($testimonial);
        $this->getJson("/api/v1/admin/blogs/{$blog->id}")->assertOk()->assertJsonPath('data.widgets.0.id', $faq->id);

        $this->postJson('/api/v1/admin/blogs', [
            'title' => 'Invalid',
            'content' => '<p>Content</p>',
            'status' => 'inactive',
            'widgets' => [['type' => 'testimonial', 'fields' => ['rating' => 9]], ['type' => 'unknown']],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['widgets.0.fields.name', 'widgets.0.fields.rating', 'widgets.1.type']);
    }

    public function test_published_blogs_include_their_widgets(): void
    {
        $blog = Blog::factory()->published()->create();
        $photo = MediaFile::factory()->create();
        Widget::factory()->for($blog, 'widgetable')->ofType(WidgetType::query()->where('key', 'testimonial')->sole(), ['name' => 'Ada', 'client_image' => $photo->path])->create(['image_path' => $photo->path]);

        $this->getJson("/api/v1/blogs/{$blog->slug}")
            ->assertOk()
            ->assertJsonPath('data.author.name', $blog->author->name)
            ->assertJsonMissingPath('data.category_ids')
            ->assertJsonPath('data.widgets.0.type', 'testimonial')
            ->assertJsonPath('data.widgets.0.fields.name', 'Ada')
            ->assertJsonPath('data.widgets.0.image_url', Storage::disk('public')->url($photo->path))
            ->assertJsonMissingPath('data.widgets.0.image')
            ->assertJsonPath('data.widgets.0.fields.client_image_url', Storage::disk('public')->url($photo->path))
            ->assertJsonMissingPath('data.widgets.0.fields.client_image')
            ->assertJsonMissingPath('data.author_name');

        $this->getJson('/api/v1/blogs')->assertOk()->assertJsonMissingPath('data.0.widgets');
        $this->assertDatabaseHas('widgets', ['widgetable_type' => 'blog', 'widgetable_id' => $blog->id]);
    }
}
