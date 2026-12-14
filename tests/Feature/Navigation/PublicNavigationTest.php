<?php

namespace Tests\Feature\Navigation;

use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What visitors get: the public navigation API and the Blade-rendered website menus.
 */
class PublicNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_location_endpoint_returns_the_assigned_menu_as_a_nested_tree_in_order(): void
    {
        $menu = Menu::factory()->assignedTo('header')->create(['name' => 'Main', 'slug' => 'main']);
        $second = MenuItem::factory()->for($menu)->create(['label' => 'Second', 'url' => '/second', 'position' => 1]);
        $first = MenuItem::factory()->for($menu)->mega(3)->create(['label' => 'First', 'url' => '/first', 'position' => 0, 'icon' => 'home', 'badge' => 'New']);
        $child = MenuItem::factory()->childOf($first)->create(['label' => 'Child', 'url' => '/first/child']);
        MenuItem::factory()->childOf($child)->create(['label' => 'Grandchild', 'url' => '/first/child/deep']);

        $this->getJson('/api/v1/navigation/header')
            ->assertOk()
            ->assertJsonPath('data.slug', 'main')
            ->assertJsonMissingPath('data.settings')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.label', 'First')
            ->assertJsonPath('data.items.0.url', '/first')
            ->assertJsonPath('data.items.0.icon', 'home')
            ->assertJsonPath('data.items.0.icon_path', config('navigation.icons.home'))
            ->assertJsonPath('data.items.0.badge', 'New')
            ->assertJsonPath('data.items.0.is_mega', true)
            ->assertJsonPath('data.items.0.mega_columns', 3)
            ->assertJsonPath('data.items.0.children.0.label', 'Child')
            ->assertJsonPath('data.items.0.children.0.children.0.url', '/first/child/deep')
            ->assertJsonPath('data.items.1.id', $second->id)
            ->assertJsonPath('data.items.1.children', []);
    }

    public function test_post_and_category_items_link_to_their_current_slug(): void
    {
        $menu = Menu::factory()->assignedTo('header')->create();
        $post = Post::factory()->published()->create(['slug' => 'hello-world']);
        $category = Category::factory()->create(['slug' => 'news']);
        MenuItem::factory()->for($menu)->forPost($post)->create(['position' => 0]);
        MenuItem::factory()->for($menu)->forCategory($category)->create(['position' => 1]);

        $this->getJson('/api/v1/navigation/header')
            ->assertOk()
            ->assertJsonPath('data.items.0.url', '/posts/hello-world')
            ->assertJsonPath('data.items.1.url', '/categories/news');
    }

    public function test_renaming_linked_content_updates_the_menu_link_immediately(): void
    {
        $menu = Menu::factory()->assignedTo('header')->create();
        $post = Post::factory()->published()->create(['slug' => 'old-slug']);
        MenuItem::factory()->for($menu)->forPost($post)->create();

        $this->getJson('/api/v1/navigation/header')->assertJsonPath('data.items.0.url', '/posts/old-slug');

        $post->update(['slug' => 'new-slug']);

        $this->getJson('/api/v1/navigation/header')->assertJsonPath('data.items.0.url', '/posts/new-slug');
    }

    public function test_items_visitors_must_not_see_are_left_out_together_with_their_submenu(): void
    {
        $menu = Menu::factory()->assignedTo('header')->create();
        $visible = MenuItem::factory()->for($menu)->create(['label' => 'Visible', 'position' => 0]);
        $inactive = MenuItem::factory()->for($menu)->inactive()->create(['position' => 1]);
        MenuItem::factory()->childOf($inactive)->create(['label' => 'Child of inactive']);
        MenuItem::factory()->for($menu)->forPost(Post::factory()->create())->create(['label' => 'Inactive post', 'position' => 2]);
        MenuItem::factory()->for($menu)->forCategory(Category::factory()->create(['is_active' => false]))->create(['label' => 'Hidden category', 'position' => 3]);

        $this->getJson('/api/v1/navigation/header')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $visible->id)
            ->assertDontSee('Child of inactive')
            ->assertDontSee('Inactive post')
            ->assertDontSee('Hidden category');
    }

    public function test_headings_have_no_url_and_new_tab_links_are_protected_with_rel(): void
    {
        $menu = Menu::factory()->assignedTo('footer')->create();
        MenuItem::factory()->for($menu)->heading()->create(['position' => 0]);
        MenuItem::factory()->for($menu)->create(['url' => 'https://example.com', 'target' => '_blank', 'rel' => 'nofollow', 'position' => 1]);

        $this->getJson('/api/v1/navigation/footer')
            ->assertOk()
            ->assertJsonPath('data.items.0.type', 'heading')
            ->assertJsonPath('data.items.0.url', null)
            ->assertJsonPath('data.items.1.rel', 'nofollow noopener noreferrer');
    }

    public function test_location_without_a_menu_returns_null_data(): void
    {
        Menu::factory()->inactive()->assignedTo('footer')->create();

        $this->getJson('/api/v1/navigation/header')->assertOk()->assertExactJson(['data' => null]);
        $this->getJson('/api/v1/navigation/footer')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_returns_404_for_a_location_that_is_not_configured(): void
    {
        $this->getJson('/api/v1/navigation/sidebar-of-doom')->assertNotFound();
    }

    public function test_index_lists_every_configured_location(): void
    {
        Menu::factory()->assignedTo('footer')->create(['slug' => 'footer-links']);

        $this->getJson('/api/v1/navigation')
            ->assertOk()
            ->assertJsonCount(count(config('navigation.locations')), 'data')
            ->assertJsonPath('data.header', null)
            ->assertJsonPath('data.footer.slug', 'footer-links');
    }

    public function test_menu_can_be_fetched_by_slug_and_unknown_or_inactive_slugs_return_404(): void
    {
        Menu::factory()->create(['slug' => 'sidebar']);
        Menu::factory()->inactive()->create(['slug' => 'retired']);

        $this->getJson('/api/v1/menus/sidebar')->assertOk()->assertJsonPath('data.slug', 'sidebar');
        $this->getJson('/api/v1/menus/retired')->assertNotFound();
        $this->getJson('/api/v1/menus/missing')->assertNotFound();
    }

    public function test_saving_a_menu_refreshes_what_the_public_api_returns(): void
    {
        $menu = Menu::factory()->assignedTo('header')->create();
        $this->getJson('/api/v1/navigation/header')->assertJsonCount(0, 'data.items');

        app(MenuService::class)->update($menu, ['items' => [
            ['key' => 'a', 'type' => 'custom', 'label' => 'Added later', 'url' => '/later'],
        ]]);

        $this->getJson('/api/v1/navigation/header')->assertJsonPath('data.items.0.label', 'Added later');
    }

    public function test_website_renders_header_and_footer_menus_with_nested_and_mega_items(): void
    {
        $header = Menu::factory()->assignedTo('header')->create(['name' => 'Main menu']);
        $products = MenuItem::factory()->for($header)->heading()->mega(2)->create(['label' => 'Products', 'position' => 0]);
        $column = MenuItem::factory()->childOf($products)->heading()->create(['label' => 'Hardware column']);
        MenuItem::factory()->childOf($column)->create(['label' => 'Laptops', 'url' => '/laptops', 'description' => 'Thin and light']);
        MenuItem::factory()->for($header)->create(['label' => 'Start page', 'url' => '/', 'position' => 1]);
        MenuItem::factory()->for($header)->create(['label' => 'Phone only', 'url' => '/app', 'visibility' => 'mobile', 'position' => 2]);

        $footer = Menu::factory()->assignedTo('footer')->create();
        MenuItem::factory()->for($footer)->create(['label' => 'Imprint', 'url' => 'https://example.com/imprint', 'target' => '_blank']);

        $this->withoutVite()
            ->view('welcome')
            ->assertSeeInOrder(['aria-label="Main menu"', 'Products', 'style="--mega-columns: 2"', 'Hardware column', 'Laptops', 'Thin and light', 'Start page'], false)
            ->assertSee('<a href="/" aria-current="page"', false)
            ->assertSee('aria-label="Main menu (mobile)"', false)
            ->assertSee('Phone only')
            ->assertSee('href="https://example.com/imprint" target="_blank" rel="noopener noreferrer"', false);
    }

    public function test_website_escapes_menu_content(): void
    {
        $menu = Menu::factory()->assignedTo('header')->create();
        MenuItem::factory()->for($menu)->create(['label' => '<script>alert("label")</script>', 'badge' => '<b>hot</b>']);

        $this->withoutVite()
            ->view('welcome')
            ->assertDontSee('<script>alert("label")</script>', false)
            ->assertDontSee('<b>hot</b>', false)
            ->assertSee('<script>alert("label")</script>');
    }

    public function test_website_renders_without_any_menus(): void
    {
        $this->withoutVite()->view('welcome')->assertSee(config('app.name'));
    }
}
