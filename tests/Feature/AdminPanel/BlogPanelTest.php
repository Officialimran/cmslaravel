<?php

namespace Tests\Feature\AdminPanel;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Blog;
use App\Models\BlogCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Blog and blog category pages of the Inertia admin panel, exercised through the session guard.
 */
class BlogPanelTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_blogs_page_lists_filters_and_offers_category_options(): void
    {
        $category = BlogCategory::factory()->create(['name' => 'Guides']);
        $match = Blog::factory()->published()->featured()->hasAttached($category, [], 'categories')->create(['title' => 'Findable Guide']);
        Blog::factory()->create(['title' => 'Findable Draft']);

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get("/admin/blogs?search=Findable&status=active&category_id={$category->id}&is_featured=1&sort=title")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Blogs/Index')
                ->has('blogs.data', 1)
                ->where('blogs.data.0.id', $match->id)
                ->where('blogs.data.0.categories.0.name', 'Guides')
                ->missing('blogs.data.0.content')
                ->where('blogs.meta.total', 1)
                ->where('filters.search', 'Findable')
                ->where('filters.sort', 'title')
                ->has('categories', 1)
                ->where('categories.0.name', 'Guides'));
    }

    public function test_blog_can_be_created_and_updated_through_the_panel_forms(): void
    {
        $editor = $this->createAdmin(AdminRole::Editor);
        [$first, $second] = BlogCategory::factory(2)->create();

        $this->actingAs($editor, Admin::WEB_GUARD)
            ->get('/admin/blogs/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Blogs/Form')->where('blog', null)->has('categories', 2));

        $this->post('/admin/blogs', [
            'title' => 'Panel Blog',
            'subheading' => 'From the panel',
            'content' => '<p>Hello <script>alert(1)</script></p>',
            'status' => 'inactive',
            'is_featured' => '1',
            'is_trending' => '0',
            'is_home' => '0',
            'category_ids' => [$first->id, $second->id],
            'thumbnail' => UploadedFile::fake()->image('thumb.jpg', 600, 400),
        ])
            ->assertRedirect('/admin/blogs')
            ->assertSessionHasNoErrors();

        $blog = Blog::where('slug', 'panel-blog')->firstOrFail();
        $this->assertSame('<p>Hello </p>', $blog->content);
        $this->assertTrue($blog->is_featured);
        $this->assertTrue($blog->author->is($editor));
        $this->assertCount(2, $blog->categories);
        Storage::disk('public')->assertExists($blog->thumbnail_path);

        $this->get("/admin/blogs/{$blog->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Blogs/Form')
                ->where('blog.id', $blog->id)
                ->where('blog.content', '<p>Hello </p>')
                ->where('blog.category_ids', [$first->id, $second->id])
                ->has('blog.thumbnail_url'));

        // The panel sends "no categories" as an empty value because multipart cannot carry an empty array.
        $this->post("/admin/blogs/{$blog->id}", [
            '_method' => 'put',
            'title' => 'Panel Blog Updated',
            'slug' => 'panel-blog',
            'content' => '<p>Updated</p>',
            'status' => 'active',
            'is_featured' => '0',
            'is_trending' => '1',
            'is_home' => '1',
            'category_ids' => '',
            'remove_thumbnail' => '1',
        ])->assertRedirect('/admin/blogs')->assertSessionHasNoErrors();

        $blog->refresh();
        $this->assertSame('Panel Blog Updated', $blog->title);
        $this->assertFalse($blog->is_featured);
        $this->assertTrue($blog->is_trending);
        $this->assertTrue($blog->is_home);
        $this->assertNotNull($blog->published_at);
        $this->assertNull($blog->thumbnail_path);
        $this->assertCount(0, $blog->categories);
    }

    public function test_blog_validation_errors_return_to_the_form(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->from('/admin/blogs/create')
            ->post('/admin/blogs', ['title' => '', 'content' => '', 'status' => 'inactive'])
            ->assertRedirect('/admin/blogs/create')
            ->assertSessionHasErrors(['title', 'content']);
    }

    public function test_blog_can_be_deleted_only_with_permission(): void
    {
        $blog = Blog::factory()->create();

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->from('/admin/blogs')
            ->delete("/admin/blogs/{$blog->id}")
            ->assertRedirect('/admin/blogs');
        $this->assertNotSoftDeleted($blog);

        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD)
            ->from('/admin/blogs')
            ->delete("/admin/blogs/{$blog->id}")
            ->assertRedirect('/admin/blogs');
        $this->assertSoftDeleted($blog);
    }

    public function test_blog_categories_can_be_managed_through_the_panel(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD)
            ->get('/admin/blog-categories/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('BlogCategories/Form')->where('category', null));

        $this->from('/admin/blog-categories/create')
            ->post('/admin/blog-categories', [
                'name' => 'Panel Category',
                'description' => 'Created in the panel.',
                'status' => 'active',
                'image' => UploadedFile::fake()->image('category.jpg', 400, 300),
            ])
            ->assertRedirect('/admin/blog-categories')
            ->assertSessionHasNoErrors();

        $category = BlogCategory::where('slug', 'panel-category')->firstOrFail();
        Storage::disk('public')->assertExists($category->image_path);

        $this->get('/admin/blog-categories?search=Panel&status=active')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BlogCategories/Index')
                ->has('categories.data', 1)
                ->where('categories.data.0.id', $category->id)
                ->where('categories.data.0.blogs_count', 0)
                ->has('categories.data.0.image_url')
                ->where('filters.search', 'Panel'));

        $this->get("/admin/blog-categories/{$category->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BlogCategories/Form')
                ->where('category.id', $category->id)
                ->where('category.name', 'Panel Category')
                ->has('category.image_url'));

        $this->from("/admin/blog-categories/{$category->id}/edit")->post("/admin/blog-categories/{$category->id}", [
            '_method' => 'put',
            'name' => 'Panel Category Renamed',
            'slug' => 'panel-category',
            'status' => 'inactive',
            'remove_image' => '1',
        ])->assertRedirect('/admin/blog-categories')->assertSessionHasNoErrors();

        $category->refresh();
        $this->assertSame('Panel Category Renamed', $category->name);
        $this->assertSame('inactive', $category->status->value);
        $this->assertNull($category->image_path);

        $this->from('/admin/blog-categories')->delete("/admin/blog-categories/{$category->id}")->assertRedirect('/admin/blog-categories');
        $this->assertModelMissing($category);
    }

    public function test_blog_pages_require_their_permissions_and_appear_in_the_navigation(): void
    {
        $this->actingAs(Admin::factory()->create()->refresh(), Admin::WEB_GUARD)
            ->get('/admin/blogs')
            ->assertForbidden();
        $this->get('/admin/blog-categories')->assertForbidden();

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get('/admin/blogs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('navigation.1.items.2.label', 'Blogs')
                ->where('navigation.1.items.2.active', true)
                ->where('navigation.1.items.3.label', 'Blog Categories'));
    }
}
