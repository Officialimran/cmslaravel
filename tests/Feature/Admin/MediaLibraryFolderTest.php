<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Media Library folders: creating, nesting, renaming, moving and deleting.
 */
class MediaLibraryFolderTest extends TestCase
{
    use RefreshDatabase;

    private const FOLDERS_URL = '/api/v1/admin/media/folders';

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_folder_list_includes_file_counts_library_totals_and_upload_rules(): void
    {
        $brand = MediaFolder::factory()->create(['name' => 'Brand']);
        $logos = MediaFolder::factory()->inside($brand)->create(['name' => 'Logos']);
        MediaFile::factory()->count(2)->inFolder($logos)->create();
        MediaFile::factory()->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->getJson(self::FOLDERS_URL)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', fn (array $folder) => $folder['id'] === $brand->id && $folder['parent_id'] === null && $folder['files_count'] === 0)
            ->assertJsonPath('data.1', fn (array $folder) => $folder['id'] === $logos->id && $folder['parent_id'] === $brand->id && $folder['files_count'] === 2)
            ->assertJsonPath('meta.root_files_count', 1)
            ->assertJsonPath('meta.total_files_count', 3)
            ->assertJsonPath('meta.upload_rules.0', [
                'type' => 'image',
                'label' => 'Image',
                'extensions' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
                'max_bytes' => 10 * 1024 * 1024,
            ]);
    }

    public function test_folder_can_be_created_at_the_root_and_inside_another_folder(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor);

        $parentId = $this->asAdmin($admin)->postJson(self::FOLDERS_URL, ['name' => 'Brand'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Brand')
            ->assertJsonPath('data.parent_id', null)
            ->json('data.id');

        $this->postJson(self::FOLDERS_URL, ['name' => 'Logos', 'parent_id' => $parentId])
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $parentId);

        $this->assertDatabaseHas('media_folders', ['name' => 'Logos', 'parent_id' => $parentId]);
    }

    public function test_folder_name_must_be_unique_within_its_parent_only(): void
    {
        $brand = MediaFolder::factory()->create(['name' => 'Brand']);
        MediaFolder::factory()->create(['name' => 'Logos']);
        $admin = $this->createAdmin();

        $this->asAdmin($admin)->postJson(self::FOLDERS_URL, ['name' => 'Logos'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'A folder with this name already exists here.']);

        $this->postJson(self::FOLDERS_URL, ['name' => 'Logos', 'parent_id' => $brand->id])->assertCreated();

        $this->postJson(self::FOLDERS_URL, ['name' => 'Logos', 'parent_id' => $brand->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'A folder with this name already exists here.']);
    }

    public function test_folder_name_is_required_and_may_not_contain_slashes(): void
    {
        $admin = $this->createAdmin();

        $this->asAdmin($admin)->postJson(self::FOLDERS_URL, ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'The name field is required.']);

        $this->postJson(self::FOLDERS_URL, ['name' => 'a/b'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'The folder name may not contain slashes.']);
    }

    public function test_folder_can_be_renamed_without_sending_its_parent(): void
    {
        $brand = MediaFolder::factory()->create();
        $folder = MediaFolder::factory()->inside($brand)->create(['name' => 'Old']);

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->putJson(self::FOLDERS_URL."/{$folder->id}", ['name' => 'New'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.parent_id', $brand->id);
    }

    public function test_folder_can_be_moved_to_another_folder(): void
    {
        $archive = MediaFolder::factory()->create();
        $folder = MediaFolder::factory()->create(['name' => 'Events']);

        $this->asAdmin($this->createAdmin())
            ->putJson(self::FOLDERS_URL."/{$folder->id}", ['name' => 'Events', 'parent_id' => $archive->id])
            ->assertOk()
            ->assertJsonPath('data.parent_id', $archive->id);

        $this->assertSame($archive->id, $folder->fresh()->parent_id);
    }

    public function test_folder_cannot_be_moved_into_itself_or_its_own_subfolder(): void
    {
        $folder = MediaFolder::factory()->create(['name' => 'Events']);
        $child = MediaFolder::factory()->inside($folder)->create();
        $grandchild = MediaFolder::factory()->inside($child)->create();
        $admin = $this->createAdmin();

        foreach ([$folder, $grandchild] as $target) {
            $this->asAdmin($admin)
                ->putJson(self::FOLDERS_URL."/{$folder->id}", ['name' => 'Events', 'parent_id' => $target->id])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['parent_id' => 'A folder cannot be moved into itself or one of its own subfolders.']);
        }

        $this->assertNull($folder->fresh()->parent_id);
    }

    public function test_deleting_a_folder_removes_its_subfolders_and_moves_their_files_to_the_parent(): void
    {
        $parent = MediaFolder::factory()->create();
        $folder = MediaFolder::factory()->inside($parent)->create();
        $child = MediaFolder::factory()->inside($folder)->create();
        $fileInFolder = MediaFile::factory()->inFolder($folder)->create();
        $fileInChild = MediaFile::factory()->inFolder($child)->create();

        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->deleteJson(self::FOLDERS_URL."/{$folder->id}")
            ->assertNoContent();

        $this->assertModelMissing($folder);
        $this->assertModelMissing($child);
        $this->assertModelExists($parent);
        $this->assertSame($parent->id, $fileInFolder->fresh()->folder_id);
        $this->assertSame($parent->id, $fileInChild->fresh()->folder_id);
    }

    public function test_deleting_a_top_level_folder_moves_its_files_to_the_library_root(): void
    {
        $folder = MediaFolder::factory()->create();
        $file = MediaFile::factory()->inFolder($folder)->create();

        $this->asAdmin($this->createAdmin())
            ->deleteJson(self::FOLDERS_URL."/{$folder->id}")
            ->assertNoContent();

        $this->assertModelExists($file);
        $this->assertNull($file->fresh()->folder_id);
    }

    public function test_returns_403_when_an_editor_deletes_a_folder(): void
    {
        $folder = MediaFolder::factory()->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->deleteJson(self::FOLDERS_URL."/{$folder->id}")
            ->assertForbidden();

        $this->assertModelExists($folder);
    }
}
