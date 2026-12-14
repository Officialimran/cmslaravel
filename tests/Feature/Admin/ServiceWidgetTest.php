<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\Service;
use App\Models\Widget;
use App\Models\WidgetType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Widgets on services: added from the service form, saved through the admin API and returned by the public API.
 */
class ServiceWidgetTest extends TestCase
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

    public function test_service_form_offers_the_widget_types_and_saves_widgets(): void
    {
        $photo = MediaFile::factory()->create();

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get('/admin/services/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Services/Form')->has('widgetTypes', 2)->where('widgetTypes.1.key', 'faq'));

        $this->post('/admin/services', [
            'title' => 'Service with widgets',
            'content' => '<p>Content</p>',
            'status' => '0',
            'widgets' => json_encode([
                ['type' => 'faq', 'title' => 'Questions', 'items' => [['question' => 'Why?', 'answer' => '<p>Because.</p>']]],
                ['type' => 'testimonial', 'image' => $photo->path, 'fields' => ['name' => 'Ada', 'rating' => 4]],
            ]),
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/services');

        $service = Service::query()->where('slug', 'service-with-widgets')->sole();
        $this->assertDatabaseHas('widgets', ['widgetable_type' => 'service', 'widgetable_id' => $service->id, 'type' => 'faq']);

        $this->get("/admin/services/{$service->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('service.widgets.0.type', 'faq')
                ->where('service.widgets.0.title', 'Questions')
                ->where('service.widgets.0.items.0.question', 'Why?')
                ->where('service.widgets.1.type', 'testimonial')
                ->where('service.widgets.1.image', $photo->path)
                ->where('service.widgets.1.fields.name', 'Ada')
                ->where('service.widgets.1.fields.rating', 4));
    }

    public function test_service_widgets_are_managed_through_the_admin_api(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Manager));

        $id = $this->postJson('/api/v1/admin/services', [
            'title' => 'API service',
            'content' => '<p>Content</p>',
            'status' => 0,
            'widgets' => [
                ['type' => 'testimonial', 'title' => 'Kind words', 'fields' => ['name' => 'Ada']],
                ['type' => 'faq', 'items' => [['question' => 'How?', 'answer' => '<p>Like this.</p>']]],
            ],
        ])
            ->assertCreated()
            ->assertJsonCount(2, 'data.widgets')
            ->assertJsonPath('data.widgets.0.fields.rating', 5)
            ->json('data.id');

        $kept = Widget::query()->where('type', 'faq')->sole();

        // Updating without "widgets" leaves them untouched; an empty list removes them all.
        $this->putJson("/api/v1/admin/services/{$id}", ['title' => 'API service', 'slug' => 'api-service', 'content' => '<p>Changed</p>', 'status' => 0])
            ->assertOk()
            ->assertJsonCount(2, 'data.widgets');

        $this->putJson("/api/v1/admin/services/{$id}", [
            'title' => 'API service', 'slug' => 'api-service', 'content' => '<p>Changed</p>', 'status' => 0,
            'widgets' => [['id' => $kept->id, 'type' => 'testimonial', 'items' => [['question' => 'Still?', 'answer' => '<p>Yes.</p>']]]],
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data.widgets')
            ->assertJsonPath('data.widgets.0.id', $kept->id)
            ->assertJsonPath('data.widgets.0.type', 'faq')
            ->assertJsonPath('data.widgets.0.items.0.question', 'Still?');

        $this->getJson("/api/v1/admin/services/{$id}")->assertOk()->assertJsonCount(1, 'data.widgets');

        $this->putJson("/api/v1/admin/services/{$id}", ['title' => 'API service', 'slug' => 'api-service', 'content' => '<p>Changed</p>', 'status' => 0, 'widgets' => []])
            ->assertOk()
            ->assertJsonCount(0, 'data.widgets');
    }

    public function test_public_service_endpoints_return_content_and_widgets(): void
    {
        $service = Service::factory()->published()->create();
        $service->widgets()->create(['type' => 'faq', 'title' => 'Questions', 'position' => 0, 'items' => [['question' => 'Why?', 'answer' => '<p>Because.</p>']]]);

        $this->getJson('/api/v1/services')
            ->assertOk()
            ->assertJsonPath('data.0.content', $service->content)
            ->assertJsonPath('data.0.widgets.0.title', 'Questions')
            ->assertJsonMissingPath('data.0.category_ids');

        $this->getJson("/api/v1/services/{$service->slug}")
            ->assertOk()
            ->assertJsonPath('data.content', $service->content)
            ->assertJsonPath('data.widgets.0.type', 'faq')
            ->assertJsonPath('data.widgets.0.items.0.question', 'Why?');
    }

    public function test_widgets_are_kept_when_a_service_is_soft_deleted_and_removed_when_force_deleted(): void
    {
        $service = Service::factory()->create();
        $service->widgets()->create(['type' => 'faq', 'position' => 0]);

        $service->delete();
        $this->assertDatabaseCount('widgets', 1);

        $service->forceDelete();
        $this->assertDatabaseCount('widgets', 0);
    }
}
