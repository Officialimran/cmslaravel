<?php

namespace Tests\Feature\AdminPanel;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Page;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Pages in the Inertia admin panel.
 */
class PagePanelTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_page_is_created_and_listed(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->post('/admin/pages', ['title' => 'Contact', 'status' => 'inactive'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/pages');

        $page = Page::query()->sole();
        $this->assertSame('contact', $page->slug);

        $this->get('/admin/pages?search=Contact')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('Pages/Index')
                ->has('pages.data', 1)
                ->where('pages.data.0.title', 'Contact'));

        $this->get("/admin/pages/{$page->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia->component('Pages/Form')->where('page.id', $page->id));
    }

    public function test_navigation_offers_pages_but_no_widget_library(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD)
            ->get('/admin/pages')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('navigation.1.items.0.label', 'Pages')
                ->where('navigation.1.items.0.active', true)
                ->where('navigation.1.items.1.label', 'Widgets')
                ->where('navigation.1.items.2.label', 'Posts'));

        $this->get('/admin/widgets')->assertNotFound();
    }
}
