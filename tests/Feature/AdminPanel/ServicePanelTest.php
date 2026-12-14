<?php

namespace Tests\Feature\AdminPanel;

use App\Enums\AdminRole;
use App\Enums\ServiceStatus;
use App\Models\Admin;
use App\Models\Service;
use App\Models\ServiceCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Service pages of the Inertia admin panel, exercised through the session guard.
 */
class ServicePanelTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_services_page_lists_filters_and_offers_category_options(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Consulting']);
        $match = Service::factory()->published()->featured()->hasAttached($category, [], 'categories')->create(['title' => 'Findable Consulting']);
        Service::factory()->create(['title' => 'Findable Draft']);

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get("/admin/services?search=Findable&status=1&category_id={$category->id}&is_featured=1&sort=title")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Services/Index')
                ->has('services.data', 1)
                ->where('services.data.0.id', $match->id)
                ->where('services.data.0.status', 1)
                ->where('services.data.0.categories.0.name', 'Consulting')
                ->missing('services.data.0.content')
                ->where('services.meta.total', 1)
                ->where('filters.search', 'Findable')
                ->where('filters.sort', 'title')
                ->has('categories', 1)
                ->where('categories.0.name', 'Consulting'));
    }

    public function test_service_can_be_created_and_updated_through_the_panel_forms(): void
    {
        $editor = $this->createAdmin(AdminRole::Editor);
        [$first, $second] = ServiceCategory::factory(2)->create();

        $this->actingAs($editor, Admin::WEB_GUARD)
            ->get('/admin/services/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Services/Form')->where('service', null)->has('categories', 2));

        $this->post('/admin/services', [
            'title' => 'Panel Service',
            'subheading' => 'From the panel',
            'content' => '<p>Hello <script>alert(1)</script></p>',
            'status' => '0',
            'is_featured' => '1',
            'is_trending' => '0',
            'is_home' => '0',
            'category_ids' => [$first->id, $second->id],
            'thumbnail' => UploadedFile::fake()->image('thumb.jpg', 600, 400),
        ])
            ->assertRedirect('/admin/services')
            ->assertSessionHasNoErrors();

        $service = Service::where('slug', 'panel-service')->firstOrFail();
        $this->assertSame('<p>Hello </p>', $service->content);
        $this->assertSame(ServiceStatus::Inactive, $service->status);
        $this->assertNull($service->published_at);
        $this->assertTrue($service->is_featured);
        $this->assertTrue($service->author->is($editor));
        $this->assertCount(2, $service->categories);
        Storage::disk('public')->assertExists($service->thumbnail_path);

        $this->get("/admin/services/{$service->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Services/Form')
                ->where('service.id', $service->id)
                ->where('service.content', '<p>Hello </p>')
                ->where('service.status', 0)
                ->where('service.category_ids', [$first->id, $second->id])
                ->has('service.thumbnail_url'));

        // The panel sends "no categories" as an empty value because multipart cannot carry an empty array.
        $this->post("/admin/services/{$service->id}", [
            '_method' => 'put',
            'title' => 'Panel Service Updated',
            'slug' => 'panel-service',
            'content' => '<p>Updated</p>',
            'status' => '1',
            'is_featured' => '0',
            'is_trending' => '1',
            'is_home' => '1',
            'category_ids' => '',
            'remove_thumbnail' => '1',
        ])->assertRedirect('/admin/services')->assertSessionHasNoErrors();

        $service->refresh();
        $this->assertSame('Panel Service Updated', $service->title);
        $this->assertSame(ServiceStatus::Active, $service->status);
        $this->assertFalse($service->is_featured);
        $this->assertTrue($service->is_trending);
        $this->assertTrue($service->is_home);
        $this->assertNotNull($service->published_at);
        $this->assertNull($service->thumbnail_path);
        $this->assertCount(0, $service->categories);
    }

    public function test_service_validation_errors_return_to_the_form(): void
    {
        Service::factory()->create(['slug' => 'taken']);

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->from('/admin/services/create')
            ->post('/admin/services', ['title' => '', 'slug' => 'taken', 'content' => '<p></p>', 'status' => '5'])
            ->assertRedirect('/admin/services/create')
            ->assertSessionHasErrors(['title', 'slug', 'content', 'status']);
    }

    public function test_service_can_be_deleted_only_with_permission(): void
    {
        $service = Service::factory()->create();

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->from('/admin/services')
            ->delete("/admin/services/{$service->id}")
            ->assertRedirect('/admin/services');
        $this->assertNotSoftDeleted($service);

        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD)
            ->from('/admin/services')
            ->delete("/admin/services/{$service->id}")
            ->assertRedirect('/admin/services');
        $this->assertSoftDeleted($service);
    }

    public function test_service_pages_require_their_permissions(): void
    {
        $service = Service::factory()->create();

        $this->actingAs(Admin::factory()->create()->refresh(), Admin::WEB_GUARD);

        $this->get('/admin/services')->assertForbidden();
        $this->get('/admin/services/create')->assertForbidden();
        $this->get("/admin/services/{$service->id}/edit")->assertForbidden();

        // Forbidden form submissions are redirected back by the panel's exception handling.
        $this->from('/admin/services')
            ->post('/admin/services', ['title' => 'Sneaky', 'content' => '<p>x</p>', 'status' => '1'])
            ->assertRedirect('/admin/services');
        $this->assertDatabaseMissing('services', ['title' => 'Sneaky']);
    }
}
