<?php

namespace Tests\Feature\AdminPanel;

use App\Models\Admin;
use App\Models\Product;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Product create / update flow in the Inertia admin panel.
 */
class ProductPanelTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_updating_a_product_returns_to_the_product_list_with_a_success_toast(): void
    {
        $product = Product::factory()->create(['tax_class' => null]);

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->from(route('admin.products.edit', $product))
            ->put(route('admin.products.update', $product), [
                'type' => 'simple',
                'name' => 'Renamed Product',
                'slug' => 'renamed-product',
                'status' => $product->status->value,
                'regular_price' => '120.00',
                'manage_stock' => false,
                'backorders' => $product->backorders->value,
            ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Product updated.']);

        $this->assertSame('Renamed Product', $product->refresh()->name);
    }

    public function test_an_invalid_update_stays_on_the_edit_page(): void
    {
        $product = Product::factory()->create(['tax_class' => null]);

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->from(route('admin.products.edit', $product))
            ->put(route('admin.products.update', $product), ['name' => ''])
            ->assertRedirect(route('admin.products.edit', $product))
            ->assertSessionHasErrors('name');
    }
}
