<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Enums\ServiceStatus;
use App\Models\Admin;
use App\Models\Service;
use App\Models\ServiceCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_service_can_be_created_with_images_and_categories(): void
    {
        $editor = $this->createAdmin(AdminRole::Editor);
        $categories = ServiceCategory::factory(2)->create();

        $response = $this->asAdmin($editor)
            ->post('/api/v1/admin/services', [
                'title' => 'Web Development',
                'subheading' => 'Sites that ship',
                'content' => '<p>Hello</p>',
                'is_featured' => '1',
                'status' => '1',
                'category_ids' => $categories->modelKeys(),
                'thumbnail' => UploadedFile::fake()->image('thumb.jpg', 600, 400),
            ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.slug', 'web-development')
            ->assertJsonPath('data.is_featured', true)
            ->assertJsonPath('data.is_home', false)
            ->assertJsonPath('data.status', ServiceStatus::Active->value)
            ->assertJsonPath('data.author.id', $editor->id)
            ->assertJsonPath('data.author.name', $editor->name)
            ->assertJsonMissingPath('data.category_ids')
            ->assertJsonPath('data.categories.*.id', $categories->modelKeys());

        $service = Service::query()->sole();
        $this->assertNotNull($service->published_at);
        Storage::disk('public')->assertExists($service->thumbnail_path);
    }

    public function test_validation_rejects_an_unknown_status(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson('/api/v1/admin/services', ['title' => 'X', 'content' => '<p>x</p>', 'status' => 'active'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_services_can_be_listed_filtered_updated_shown_and_deleted(): void
    {
        $admin = $this->createAdmin();
        $category = ServiceCategory::factory()->create();
        $active = Service::factory()->published()->hasAttached($category, [], 'categories')->create();
        Service::factory()->create();

        $this->asAdmin($admin)->getJson('/api/v1/admin/services')->assertOk()->assertJsonCount(2, 'data')->assertJsonStructure(['data' => [['content']]]);
        $this->getJson('/api/v1/admin/services?status=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $active->id);
        $this->getJson("/api/v1/admin/services?category={$category->slug}")->assertOk()->assertJsonCount(1, 'data');

        $this->putJson("/api/v1/admin/services/{$active->id}", [
            'title' => 'Renamed',
            'slug' => $active->slug,
            'content' => '<p>Updated</p>',
            'status' => 0,
            'category_ids' => [],
        ])->assertOk()->assertJsonPath('data.title', 'Renamed')->assertJsonPath('data.status', 0)->assertJsonCount(0, 'data.categories');

        $this->getJson("/api/v1/admin/services/{$active->id}")->assertOk()->assertJsonPath('data.content', '<p>Updated</p>');

        $this->deleteJson("/api/v1/admin/services/{$active->id}")->assertNoContent();
        $this->assertSoftDeleted($active);
    }

    public function test_admin_service_category_endpoint_counts_services(): void
    {
        $category = ServiceCategory::factory()->create();
        Service::factory(2)->hasAttached($category, [], 'categories')->create();

        $this->asAdmin($this->createAdmin())
            ->getJson("/api/v1/admin/service-categories/{$category->id}")
            ->assertOk()
            ->assertJsonPath('data.services_count', 2);
    }

    public function test_permissions_are_enforced(): void
    {
        $service = Service::factory()->create();

        $this->getJson('/api/v1/admin/services')->assertUnauthorized();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->deleteJson("/api/v1/admin/services/{$service->id}")
            ->assertForbidden();

        $this->forgetGuards()->asAdmin(Admin::factory()->create());
        $this->getJson('/api/v1/admin/services')->assertForbidden();
        $this->getJson('/api/v1/admin/service-categories')->assertForbidden();
    }

    public function test_public_endpoints_only_expose_published_services_and_active_categories(): void
    {
        $active = ServiceCategory::factory()->create();
        $hidden = ServiceCategory::factory()->inactive()->create();
        $published = Service::factory()->published()->onHome()->hasAttached([$active, $hidden], [], 'categories')->create();
        $other = Service::factory()->published()->create(['published_at' => now()->subWeek()]);
        $scheduled = Service::factory()->create(['status' => ServiceStatus::Active, 'published_at' => now()->addDay()]);
        $inactive = Service::factory()->create();

        $this->getJson('/api/v1/services')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.1.id', $other->id)
            ->assertJsonCount(1, 'data.0.categories')
            ->assertJsonPath('data.0.categories.0.id', $active->id)
            ->assertJsonPath('data.0.content', $published->content)
            ->assertJsonPath('data.0.widgets', []);

        $this->getJson('/api/v1/services?is_home=1')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/services?category={$active->slug}")->assertOk()->assertJsonCount(1, 'data');

        $this->getJson("/api/v1/services/{$published->slug}")->assertOk()->assertJsonPath('data.content', $published->content);
        $this->getJson("/api/v1/services/{$scheduled->slug}")->assertNotFound();
        $this->getJson("/api/v1/services/{$inactive->slug}")->assertNotFound();

        $this->getJson('/api/v1/service-categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.services_count', 1);
        $this->getJson("/api/v1/service-categories/{$active->slug}")->assertOk()->assertJsonPath('data.slug', $active->slug);
        $this->getJson("/api/v1/service-categories/{$hidden->slug}")->assertNotFound();
    }
}
