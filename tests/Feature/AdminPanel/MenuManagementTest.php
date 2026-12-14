<?php

namespace Tests\Feature\AdminPanel;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Navigation menu management in the Inertia admin panel (Appearance → Menus).
 */
class MenuManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/admin/menus')->assertRedirect('/admin/login');
    }

    public function test_admin_without_menu_permissions_cannot_open_or_change_menus(): void
    {
        $menu = Menu::factory()->create(['name' => 'Untouched']);
        $editor = $this->createAdmin(AdminRole::Editor);

        $this->actingAs($editor, Admin::WEB_GUARD)->get('/admin/menus')->assertForbidden();
        $this->get("/admin/menus/{$menu->id}/edit")->assertForbidden();

        $this->from('/admin/dashboard')
            ->put("/admin/menus/{$menu->id}", ['name' => 'Hijacked'])
            ->assertRedirect('/admin/dashboard')
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertSame('Untouched', $menu->refresh()->name);
    }

    public function test_menus_page_lists_menus_with_their_locations(): void
    {
        $menu = Menu::factory()->assignedTo('header')->create(['name' => 'Main menu']);
        MenuItem::factory(2)->for($menu)->create();

        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD)
            ->get('/admin/menus')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Menus/Index')
                ->has('menus.data', 1)
                ->where('menus.data.0.name', 'Main menu')
                ->where('menus.data.0.items_count', 2)
                ->where('menus.data.0.locations', ['header'])
                ->has('locations', count(config('navigation.locations')))
                ->where('locations.0.key', 'header')
                ->where('locations.0.menu_id', $menu->id)
                ->has('menuOptions', 1));
    }

    public function test_menu_is_created_with_a_generated_slug_and_opens_in_the_builder(): void
    {
        $response = $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->post('/admin/menus', ['name' => 'Main Menu']);

        $menu = Menu::where('slug', 'main-menu')->firstOrFail();
        $response->assertRedirect("/admin/menus/{$menu->id}/edit")->assertSessionHasNoErrors();
    }

    public function test_menu_name_is_required_and_slug_must_be_unique(): void
    {
        Menu::factory()->create(['slug' => 'taken']);
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD);

        $this->post('/admin/menus', [])->assertSessionHasErrors(['name', 'slug']);
        $this->post('/admin/menus', ['name' => 'Another', 'slug' => 'taken'])->assertSessionHasErrors(['slug']);
    }

    public function test_builder_page_provides_the_menu_items_and_linked_content_state(): void
    {
        $menu = Menu::factory()->assignedTo('footer')->create();
        $inactive = Post::factory()->create(['title' => 'Unfinished']);
        $parent = MenuItem::factory()->for($menu)->create(['label' => 'Parent', 'position' => 0]);
        MenuItem::factory()->childOf($parent)->forPost($inactive)->create();

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->get("/admin/menus/{$menu->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Menus/Edit')
                ->where('menu.id', $menu->id)
                ->where('menu.locations', ['footer'])
                ->missing('menu.settings')
                ->missing('options.settings')
                ->has('menu.items', 2)
                ->where('menu.items.0.label', 'Parent')
                ->where('menu.items.1.parent_id', $parent->id)
                ->where('menu.items.1.reference.title', 'Unfinished')
                ->where('menu.items.1.reference.is_public', false)
                ->has('icons.home')
                ->has('postOptions', 1)
                ->has('categoryOptions')
                ->where('options.megaColumns', ['min' => 2, 'max' => 6]));
    }

    public function test_saving_the_builder_stores_the_tree_order_and_every_item_option(): void
    {
        $menu = Menu::factory()->create();
        $category = Category::factory()->create();

        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD)
            ->from("/admin/menus/{$menu->id}/edit")
            ->put("/admin/menus/{$menu->id}", [
                'name' => 'Renamed',
                'slug' => 'renamed',
                'items' => [
                    ['key' => 'shop', 'parent_key' => null, 'type' => 'heading', 'label' => 'Shop', 'is_mega' => true, 'mega_columns' => 3],
                    ['key' => 'column', 'parent_key' => 'shop', 'type' => 'category', 'reference_id' => $category->id, 'label' => 'Column'],
                    [
                        'key' => 'deep', 'parent_key' => 'column', 'type' => 'custom', 'label' => 'Deep link', 'url' => 'https://example.com/deep',
                        'target' => '_blank', 'rel' => 'nofollow', 'icon' => 'star', 'description' => 'Three levels down', 'badge' => 'Hot',
                        'css_class' => 'font-bold', 'style' => 'button', 'visibility' => 'desktop', 'is_active' => false,
                    ],
                    ['key' => 'second', 'parent_key' => 'shop', 'type' => 'custom', 'label' => 'Second column', 'url' => '/second'],
                    ['key' => 'contact', 'parent_key' => null, 'type' => 'custom', 'label' => 'Contact', 'url' => '#contact'],
                ],
            ])
            ->assertRedirect("/admin/menus/{$menu->id}/edit")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Menu saved.']);

        $menu->refresh();
        $this->assertSame('Renamed', $menu->name);

        $items = $menu->items()->get()->keyBy('label');
        $this->assertCount(5, $items);

        $this->assertNull($items['Shop']->parent_id);
        $this->assertTrue($items['Shop']->is_mega);
        $this->assertSame(3, $items['Shop']->mega_columns);
        $this->assertSame([0, 1], [$items['Shop']->position, $items['Contact']->position]);

        $this->assertSame($items['Shop']->id, $items['Column']->parent_id);
        $this->assertSame($category->id, $items['Column']->reference_id);
        $this->assertSame([0, 1], [$items['Column']->position, $items['Second column']->position]);

        $deep = $items['Deep link'];
        $this->assertSame($items['Column']->id, $deep->parent_id);
        $this->assertSame(
            ['https://example.com/deep', '_blank', 'nofollow', 'star', 'Three levels down', 'Hot', 'font-bold', 'button', 'desktop', false],
            [$deep->url, $deep->target, $deep->rel, $deep->icon, $deep->description, $deep->badge, $deep->css_class, $deep->style, $deep->visibility, $deep->is_active],
        );
    }

    public function test_saving_keeps_existing_items_moves_them_and_deletes_the_ones_left_out(): void
    {
        $menu = Menu::factory()->create();
        $kept = MenuItem::factory()->for($menu)->create(['label' => 'Kept', 'position' => 0]);
        $removedParent = MenuItem::factory()->for($menu)->create(['label' => 'Removed parent', 'position' => 1]);
        $rescuedChild = MenuItem::factory()->childOf($removedParent)->create(['label' => 'Rescued child']);
        $removedChild = MenuItem::factory()->childOf($removedParent)->create(['label' => 'Removed child']);

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->put("/admin/menus/{$menu->id}", [
                'name' => $menu->name,
                'slug' => $menu->slug,
                'items' => [
                    ['id' => $rescuedChild->id, 'key' => 'rescued', 'parent_key' => null, 'type' => 'custom', 'label' => 'Rescued child', 'url' => '/rescued'],
                    ['id' => $kept->id, 'key' => 'kept', 'parent_key' => 'rescued', 'type' => 'custom', 'label' => 'Kept (renamed)', 'url' => '/kept'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('menu_items', 2);
        $this->assertModelMissing($removedParent);
        $this->assertModelMissing($removedChild);
        $this->assertDatabaseHas('menu_items', ['id' => $rescuedChild->id, 'parent_id' => null, 'position' => 0]);
        $this->assertDatabaseHas('menu_items', ['id' => $kept->id, 'parent_id' => $rescuedChild->id, 'label' => 'Kept (renamed)']);
    }

    public function test_only_top_level_items_can_be_mega_menus(): void
    {
        $menu = Menu::factory()->create();

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->put("/admin/menus/{$menu->id}", [
                'name' => $menu->name,
                'slug' => $menu->slug,
                'items' => [
                    ['key' => 'top', 'type' => 'heading', 'label' => 'Top'],
                    ['key' => 'nested', 'parent_key' => 'top', 'type' => 'heading', 'label' => 'Nested', 'is_mega' => true],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_items', ['label' => 'Nested', 'is_mega' => false]);
    }

    public function test_unsafe_or_incomplete_items_are_rejected_and_nothing_is_saved(): void
    {
        $menu = Menu::factory()->create();
        $otherMenuItem = MenuItem::factory()->create();
        $base = ['name' => $menu->name, 'slug' => $menu->slug];
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD);

        $this->put("/admin/menus/{$menu->id}", [...$base, 'items' => [
            ['key' => 'a', 'type' => 'custom', 'label' => 'Script', 'url' => 'javascript:alert(1)'],
            ['key' => 'b', 'type' => 'custom', 'label' => '', 'url' => '/ok'],
            ['key' => 'c', 'type' => 'custom', 'label' => 'Bad icon', 'url' => '/ok', 'icon' => 'not-an-icon'],
            ['key' => 'd', 'type' => 'custom', 'label' => 'Bad image', 'url' => '/ok', 'image_path' => 'posts/../../.env'],
            ['key' => 'e', 'type' => 'custom', 'label' => 'Bad class', 'url' => '/ok', 'css_class' => '"><script>'],
            ['id' => $otherMenuItem->id, 'key' => 'f', 'type' => 'custom', 'label' => 'Foreign item', 'url' => '/ok'],
        ]])->assertSessionHasErrors([
            'items.0.url' => 'The link must be a web address (https://…), a site path starting with "/", an anchor starting with "#", or a mailto:/tel: link.',
            'items.1.label' => 'The navigation label field is required.',
            'items.2.icon',
            'items.3.image_path',
            'items.4.css_class',
            'items.5.id',
        ]);

        $this->put("/admin/menus/{$menu->id}", [...$base, 'items' => [
            ['key' => 'child', 'parent_key' => 'parent', 'type' => 'custom', 'label' => 'Child first', 'url' => '/child'],
            ['key' => 'parent', 'type' => 'custom', 'label' => 'No URL'],
            ['key' => 'post', 'type' => 'post', 'reference_id' => 999999, 'label' => 'Gone'],
        ]])->assertSessionHasErrors([
            'items.0.parent_key' => 'The parent of this menu item is missing or listed after it.',
            'items.1.url' => 'A custom link needs a URL.',
            'items.2.reference_id' => 'The selected post no longer exists.',
        ]);

        $this->assertDatabaseCount('menu_items', 1);
        $this->assertSame($otherMenuItem->menu_id, $otherMenuItem->refresh()->menu_id);
    }

    public function test_assigning_a_location_in_the_builder_takes_it_over_from_the_previous_menu(): void
    {
        $previous = Menu::factory()->assignedTo('header')->assignedTo('footer')->create();
        $menu = Menu::factory()->assignedTo('mobile')->create();

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->put("/admin/menus/{$menu->id}", ['name' => $menu->name, 'slug' => $menu->slug, 'locations' => ['header']])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_locations', ['location' => 'header', 'menu_id' => $menu->id]);
        $this->assertDatabaseHas('menu_locations', ['location' => 'footer', 'menu_id' => $previous->id]);
        $this->assertDatabaseMissing('menu_locations', ['location' => 'mobile']);
    }

    public function test_locations_can_be_assigned_and_cleared_from_the_locations_form(): void
    {
        $menu = Menu::factory()->assignedTo('footer')->create();
        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD);

        $this->from('/admin/menus')
            ->put('/admin/menu-locations', ['locations' => ['header' => $menu->id, 'footer' => null]])
            ->assertRedirect('/admin/menus')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_locations', ['location' => 'header', 'menu_id' => $menu->id]);
        $this->assertDatabaseMissing('menu_locations', ['location' => 'footer']);

        $this->put('/admin/menu-locations', ['locations' => ['header' => 999999]])->assertSessionHasErrors(['locations.header']);
        $this->put('/admin/menu-locations', ['locations' => ['nowhere' => $menu->id]])->assertSessionHasErrors(['locations']);
    }

    public function test_item_image_is_uploaded_and_deleted_once_no_item_uses_it(): void
    {
        Storage::fake('public');
        $menu = Menu::factory()->create();
        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD);

        $path = $this->post('/admin/media/menu-images', ['image' => UploadedFile::fake()->image('promo.png')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['url', 'path']])
            ->json('data.path');

        $this->assertStringStartsWith('menus/', $path);
        $item = ['key' => 'promo', 'type' => 'custom', 'label' => 'Promo', 'url' => '/promo'];

        $this->put("/admin/menus/{$menu->id}", ['name' => $menu->name, 'slug' => $menu->slug, 'items' => [[...$item, 'image_path' => $path]]])
            ->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($path);

        $this->put("/admin/menus/{$menu->id}", ['name' => $menu->name, 'slug' => $menu->slug, 'items' => [[...$item, 'image_path' => null]]])
            ->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($path);
    }

    public function test_menu_image_upload_requires_a_menu_permission(): void
    {
        Storage::fake('public');

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->post('/admin/media/menu-images', ['image' => UploadedFile::fake()->image('promo.png')], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_deleting_a_menu_removes_its_items_locations_and_images(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('menus/2026/11/promo.png', 'image');
        $menu = Menu::factory()->assignedTo('header')->create();
        MenuItem::factory()->for($menu)->create(['image_path' => 'menus/2026/11/promo.png']);

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->delete("/admin/menus/{$menu->id}")
            ->assertRedirect('/admin/menus');

        $this->assertModelMissing($menu);
        $this->assertDatabaseCount('menu_items', 0);
        $this->assertDatabaseCount('menu_locations', 0);
        Storage::disk('public')->assertMissing('menus/2026/11/promo.png');
    }
}
