<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Page;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Page management through the admin API, and published pages through the public API.
 */
class PageApiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_pages_can_be_managed_through_the_api(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->postJson('/api/v1/admin/pages', ['title' => 'About Us', 'status' => 'active'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'about-us');

        $page = Page::query()->sole();
        $this->assertNotNull($page->published_at);

        $this->getJson('/api/v1/admin/pages?search=about')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.widgets_count');
        $this->getJson("/api/v1/admin/pages/{$page->id}")->assertOk()->assertJsonMissingPath('data.widgets');
        $this->deleteJson("/api/v1/admin/pages/{$page->id}")->assertNoContent();
        $this->assertSoftDeleted($page);
    }

    public function test_editors_cannot_delete_pages(): void
    {
        $page = Page::factory()->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->deleteJson("/api/v1/admin/pages/{$page->id}")
            ->assertForbidden();
    }

    public function test_only_published_pages_are_public(): void
    {
        $page = Page::factory()->published()->create(['slug' => 'about', 'title' => 'About']);
        $draft = Page::factory()->create();

        $this->getJson('/api/v1/pages/about')
            ->assertOk()
            ->assertJsonPath('data.title', 'About')
            ->assertJsonPath('data.author.name', $page->author->name)
            ->assertJsonMissingPath('data.widgets');

        $this->getJson('/api/v1/pages')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/pages/{$draft->slug}")->assertNotFound();
    }
}
