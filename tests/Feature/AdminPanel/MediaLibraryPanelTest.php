<?php

namespace Tests\Feature\AdminPanel;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\MediaFile;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The Media Library page of the Inertia admin panel and the JSON endpoints
 * its browser calls with the session guard.
 */
class MediaLibraryPanelTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_media_library_page_renders_and_is_linked_in_the_navigation(): void
    {
        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get('/admin/media')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Media/Index')
                ->where('navigation.1.items.7.label', 'Media Library')
                ->where('navigation.1.items.7.active', true));
    }

    public function test_guest_is_redirected_to_the_login_page(): void
    {
        $this->get('/admin/media')->assertRedirect('/admin/login');
    }

    public function test_page_is_forbidden_and_hidden_from_navigation_without_the_media_view_permission(): void
    {
        $this->actingAs(Admin::factory()->create()->refresh(), Admin::WEB_GUARD)
            ->get('/admin/media')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 403)->where('navigation', []));
    }

    public function test_browser_can_upload_and_list_files_with_the_session(): void
    {
        Storage::fake('public');
        $editor = $this->createAdmin(AdminRole::Editor);

        $this->actingAs($editor, Admin::WEB_GUARD)
            ->post('/admin/media/files', ['file' => UploadedFile::fake()->image('hero.png')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.filename', 'hero.png')
            ->assertJsonPath('data.uploaded_by.id', $editor->id);

        $this->getJson('/admin/media/files?folder=root')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'hero');

        $this->getJson('/admin/media/folders')->assertOk()->assertJsonPath('meta.root_files_count', 1);
    }

    public function test_forbidden_browser_action_returns_a_json_403_instead_of_a_redirect(): void
    {
        $file = MediaFile::factory()->create();

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->deleteJson("/admin/media/files/{$file->id}")
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->assertModelExists($file);
    }
}
