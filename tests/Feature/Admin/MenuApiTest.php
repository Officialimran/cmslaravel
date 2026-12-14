<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Menu;
use App\Models\MenuItem;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Menu management through the token-authenticated admin API.
 */
class MenuApiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_returns_401_without_a_token(): void
    {
        $this->getJson('/api/v1/admin/menus')->assertUnauthorized();
    }

    public function test_returns_403_for_an_admin_without_menu_permissions(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->postJson('/api/v1/admin/menus', ['name' => 'Sneaky'])
            ->assertForbidden();

        $this->assertDatabaseCount('menus', 0);
    }

    public function test_manager_can_create_a_menu_with_items_and_locations(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->postJson('/api/v1/admin/menus', [
                'name' => 'Main Menu',
                'locations' => ['header'],
                'items' => [
                    ['key' => 'a', 'type' => 'custom', 'label' => 'Home', 'url' => '/'],
                    ['key' => 'b', 'parent_key' => 'a', 'type' => 'custom', 'label' => 'Nested', 'url' => '/nested'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'main-menu')
            ->assertJsonPath('data.locations', ['header'])
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.label', 'Home')
            ->assertJsonPath('data.items.0.parent_id', null);

        $home = MenuItem::where('label', 'Home')->firstOrFail();
        $this->assertDatabaseHas('menu_items', ['label' => 'Nested', 'parent_id' => $home->id]);
    }

    public function test_returns_422_for_an_unsafe_item_url(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/menus', [
                'name' => 'Main Menu',
                'items' => [['key' => 'a', 'type' => 'custom', 'label' => 'Bad', 'url' => 'javascript:alert(1)']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.url']);

        $this->assertDatabaseCount('menus', 0);
    }

    public function test_menu_can_be_listed_shown_updated_and_deleted(): void
    {
        $menu = Menu::factory()->create(['name' => 'Footer']);
        $item = MenuItem::factory()->for($menu)->create(['label' => 'Old label']);
        $this->asAdmin($this->createAdmin(AdminRole::Manager));

        $this->getJson('/api/v1/admin/menus')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.items_count', 1);

        $this->getJson("/api/v1/admin/menus/{$menu->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.label', 'Old label');

        $this->putJson("/api/v1/admin/menus/{$menu->id}", [
            'name' => 'Footer links',
            'slug' => $menu->slug,
            'items' => [['id' => $item->id, 'key' => 'a', 'type' => 'custom', 'label' => 'New label', 'url' => '/new']],
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Footer links')
            ->assertJsonPath('data.items.0.id', $item->id)
            ->assertJsonPath('data.items.0.label', 'New label');

        $this->deleteJson("/api/v1/admin/menus/{$menu->id}")->assertNoContent();
        $this->assertModelMissing($menu);
    }

    public function test_locations_can_be_read_and_assigned(): void
    {
        $menu = Menu::factory()->create(['name' => 'Main']);
        $this->asAdmin($this->createAdmin(AdminRole::Manager));

        $this->putJson('/api/v1/admin/menu-locations', ['locations' => ['header' => $menu->id]])
            ->assertOk()
            ->assertJsonPath('data.0.key', 'header')
            ->assertJsonPath('data.0.menu_id', $menu->id)
            ->assertJsonPath('data.0.menu_name', 'Main');

        $this->getJson('/api/v1/admin/menu-locations')
            ->assertOk()
            ->assertJsonCount(count(config('navigation.locations')), 'data')
            ->assertJsonPath('data.1.menu_id', null);
    }
}
