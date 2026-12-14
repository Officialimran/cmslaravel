<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Media Library files: upload validation, storage paths, listing, renaming,
 * moving, URL editing and deletion.
 */
class MediaLibraryFileTest extends TestCase
{
    use RefreshDatabase;

    private const FILES_URL = '/api/v1/admin/media/files';

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->travelTo('2026-12-02 10:00:00');
    }

    /**
     * Upload a file as a Super Admin and return the stored record.
     */
    private function uploadFile(UploadedFile $upload, ?MediaFolder $folder = null): MediaFile
    {
        $id = $this->asAdmin($this->createAdmin())
            ->post(self::FILES_URL, ['file' => $upload, 'folder_id' => $folder?->id], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');
        $this->forgetGuards();

        return MediaFile::findOrFail($id);
    }

    public function test_uploaded_image_is_stored_under_a_dated_path_and_described_in_the_response(): void
    {
        $admin = $this->createAdmin(AdminRole::Editor);
        $folder = MediaFolder::factory()->create(['name' => 'Team']);

        $response = $this->asAdmin($admin)->post(self::FILES_URL, [
            'file' => UploadedFile::fake()->image('Team Photo.JPG', 600, 400),
            'folder_id' => $folder->id,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Team Photo')
            ->assertJsonPath('data.filename', 'team-photo.jpg')
            ->assertJsonPath('data.extension', 'jpg')
            ->assertJsonPath('data.type', 'image')
            ->assertJsonPath('data.width', 600)
            ->assertJsonPath('data.height', 400)
            ->assertJsonPath('data.path', 'media/2026/12/team-photo.jpg')
            ->assertJsonPath('data.url_path', '2026/12/team-photo')
            ->assertJsonPath('data.url', Storage::disk('public')->url('media/2026/12/team-photo.jpg'))
            ->assertJsonPath('data.folder', ['id' => $folder->id, 'name' => 'Team'])
            ->assertJsonPath('data.uploaded_by.id', $admin->id);

        Storage::disk('public')->assertExists('media/2026/12/team-photo.jpg');
        $this->assertDatabaseHas('media_files', [
            'path' => 'media/2026/12/team-photo.jpg',
            'disk' => 'public',
            'folder_id' => $folder->id,
            'admin_id' => $admin->id,
            'mime_type' => 'image/jpeg',
        ]);
    }

    #[DataProvider('supportedDocuments')]
    public function test_supported_non_image_file_is_accepted(string $filename, string $mimeType, string $expectedType): void
    {
        $this->asAdmin($this->createAdmin())
            ->post(self::FILES_URL, ['file' => UploadedFile::fake()->create($filename, 64, $mimeType)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.type', $expectedType)
            ->assertJsonPath('data.width', null);

        Storage::disk('public')->assertExists("media/2026/12/{$filename}");
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function supportedDocuments(): array
    {
        return [
            'pdf' => ['report.pdf', 'application/pdf', 'pdf'],
            'csv detected as plain text' => ['contacts.csv', 'text/plain', 'spreadsheet'],
            'excel' => ['budget.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'spreadsheet'],
            'legacy excel' => ['budget.xls', 'application/vnd.ms-excel', 'spreadsheet'],
            'word' => ['letter.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'document'],
            'powerpoint' => ['pitch.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'presentation'],
            'video' => ['intro.mp4', 'video/mp4', 'video'],
        ];
    }

    public function test_second_upload_with_the_same_filename_gets_a_numbered_filename_instead_of_overwriting(): void
    {
        $first = $this->uploadFile(UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'));
        $second = $this->uploadFile(UploadedFile::fake()->create('report.pdf', 20, 'application/pdf'));

        $this->assertSame('media/2026/12/report.pdf', $first->path);
        $this->assertSame('media/2026/12/report-2.pdf', $second->path);
        Storage::disk('public')->assertExists([$first->path, $second->path]);
    }

    #[TestWith(['shell.php', 'text/x-php'])]
    #[TestWith(['logo.svg', 'image/svg+xml'])]
    #[TestWith(['page.html', 'text/html'])]
    public function test_upload_with_a_disallowed_extension_is_rejected(string $filename, string $mimeType): void
    {
        $this->asAdmin($this->createAdmin())
            ->post(self::FILES_URL, ['file' => UploadedFile::fake()->create($filename, 10, $mimeType)], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'file' => 'This file type is not allowed. Allowed types: jpg, jpeg, png, webp, gif, mp4, webm, mov, pdf, doc, docx, csv, xls, xlsx, ppt, pptx.',
            ]);

        $this->assertDatabaseCount('media_files', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_upload_whose_content_does_not_match_its_extension_is_rejected(): void
    {
        $this->asAdmin($this->createAdmin())
            ->post(self::FILES_URL, ['file' => UploadedFile::fake()->create('photo.jpg', 10, 'text/x-php')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => "The file's content does not match its .jpg extension."]);

        $this->assertDatabaseCount('media_files', 0);
    }

    public function test_upload_larger_than_the_limit_of_its_type_is_rejected(): void
    {
        config(['media-library.types.image.max_kilobytes' => 1024]);

        $this->asAdmin($this->createAdmin())
            ->post(self::FILES_URL, ['file' => UploadedFile::fake()->create('huge.png', 1025, 'image/png')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Image files may not be larger than 1 MB.']);
    }

    public function test_upload_without_a_file_or_into_a_missing_folder_is_rejected(): void
    {
        $this->asAdmin($this->createAdmin())
            ->postJson(self::FILES_URL, ['folder_id' => 999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'file' => 'Choose a file to upload.',
                'folder_id' => 'The selected folder no longer exists.',
            ]);
    }

    public function test_returns_401_when_no_token_is_provided(): void
    {
        $this->getJson(self::FILES_URL)->assertUnauthorized();
    }

    public function test_returns_403_when_uploading_without_the_media_create_permission(): void
    {
        $this->asAdmin(Admin::factory()->create())
            ->post(self::FILES_URL, ['file' => UploadedFile::fake()->image('photo.jpg')], ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->assertDatabaseCount('media_files', 0);
    }

    public function test_list_can_be_limited_to_the_root_or_to_one_folder(): void
    {
        $folder = MediaFolder::factory()->create();
        $inRoot = MediaFile::factory()->create();
        $inFolder = MediaFile::factory()->inFolder($folder)->create();
        $admin = $this->createAdmin();

        $this->asAdmin($admin)->getJson(self::FILES_URL.'?folder=root')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inRoot->id);

        $this->getJson(self::FILES_URL."?folder={$folder->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inFolder->id)
            ->assertJsonPath('data.0.folder.name', $folder->name);

        $this->getJson(self::FILES_URL)->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_search_matches_the_name_or_filename_in_every_folder_and_treats_wildcards_literally(): void
    {
        $folder = MediaFolder::factory()->create();
        $byName = MediaFile::factory()->inFolder($folder)->create(['name' => 'Annual Report 2026']);
        $byFilename = MediaFile::factory()->create(['name' => 'Summary', 'filename' => 'report_final.jpg']);
        MediaFile::factory()->create(['name' => 'Office Party', 'filename' => 'party.jpg']);
        $admin = $this->createAdmin();

        $this->asAdmin($admin)->getJson(self::FILES_URL.'?search=report&sort=oldest')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $byName->id)
            ->assertJsonPath('data.1.id', $byFilename->id);

        $this->getJson(self::FILES_URL.'?search=report_')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $byFilename->id);
    }

    public function test_list_can_be_filtered_by_type_and_sorted_by_name(): void
    {
        MediaFile::factory()->create(['name' => 'Zebra']);
        MediaFile::factory()->create(['name' => 'Apple']);
        $pdf = MediaFile::factory()->pdf()->create(['name' => 'Manual']);
        $admin = $this->createAdmin();

        $this->asAdmin($admin)->getJson(self::FILES_URL.'?type=pdf')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pdf->id);

        $this->getJson(self::FILES_URL.'?sort=name')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Apple')
            ->assertJsonPath('data.1.name', 'Manual')
            ->assertJsonPath('data.2.name', 'Zebra');
    }

    public function test_unknown_type_filter_is_rejected(): void
    {
        $this->asAdmin($this->createAdmin())
            ->getJson(self::FILES_URL.'?type=executable')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    }

    public function test_renaming_a_file_changes_its_name_but_not_its_url(): void
    {
        $file = $this->uploadFile(UploadedFile::fake()->image('banner.png'));

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->putJson(self::FILES_URL."/{$file->id}", ['name' => 'Homepage Banner'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Homepage Banner')
            ->assertJsonPath('data.path', 'media/2026/12/banner.png');

        $this->assertSame('Homepage Banner', $file->fresh()->name);
        Storage::disk('public')->assertExists('media/2026/12/banner.png');
    }

    public function test_moving_a_file_to_a_folder_and_back_to_the_root_keeps_its_url(): void
    {
        $file = $this->uploadFile(UploadedFile::fake()->image('banner.png'));
        $folder = MediaFolder::factory()->create();
        $admin = $this->createAdmin();

        $this->asAdmin($admin)->putJson(self::FILES_URL."/{$file->id}", ['folder_id' => $folder->id])
            ->assertOk()
            ->assertJsonPath('data.folder_id', $folder->id)
            ->assertJsonPath('data.path', 'media/2026/12/banner.png');

        $this->putJson(self::FILES_URL."/{$file->id}", ['folder_id' => null])
            ->assertOk()
            ->assertJsonPath('data.folder_id', null);

        $this->assertNull($file->fresh()->folder_id);
    }

    public function test_moving_a_file_to_a_missing_folder_is_rejected(): void
    {
        $file = MediaFile::factory()->create();

        $this->asAdmin($this->createAdmin())
            ->putJson(self::FILES_URL."/{$file->id}", ['folder_id' => 999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['folder_id' => 'The selected folder no longer exists.']);
    }

    public function test_editing_the_url_moves_the_file_on_the_disk_and_keeps_its_extension(): void
    {
        $file = $this->uploadFile(UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'));

        $this->asAdmin($this->createAdmin())
            ->putJson(self::FILES_URL."/{$file->id}", ['path' => '/Brochures/Company-Profile.pdf'])
            ->assertOk()
            ->assertJsonPath('data.path', 'media/brochures/company-profile.pdf')
            ->assertJsonPath('data.filename', 'company-profile.pdf')
            ->assertJsonPath('data.url_path', 'brochures/company-profile')
            ->assertJsonPath('data.url', Storage::disk('public')->url('media/brochures/company-profile.pdf'));

        Storage::disk('public')->assertExists('media/brochures/company-profile.pdf');
        Storage::disk('public')->assertMissing('media/2026/12/report.pdf');
        $this->assertSame('media/brochures/company-profile.pdf', $file->fresh()->path);
    }

    public function test_editing_the_url_to_one_used_by_another_file_is_rejected(): void
    {
        $existing = $this->uploadFile(UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'));
        $file = $this->uploadFile(UploadedFile::fake()->create('summary.pdf', 10, 'application/pdf'));

        $this->asAdmin($this->createAdmin())
            ->putJson(self::FILES_URL."/{$file->id}", ['path' => '2026/12/report'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['path' => 'This URL is already used by another file.']);

        $this->assertSame('media/2026/12/summary.pdf', $file->fresh()->path);
        Storage::disk('public')->assertExists([$existing->path, 'media/2026/12/summary.pdf']);
    }

    #[TestWith(['../../.env'])]
    #[TestWith(['docs/../secrets'])]
    #[TestWith(['shell.php'])]
    #[TestWith(['has space'])]
    #[TestWith(['docs//report'])]
    public function test_editing_the_url_to_an_unsafe_path_is_rejected(string $path): void
    {
        $file = $this->uploadFile(UploadedFile::fake()->image('photo.jpg'));

        $this->asAdmin($this->createAdmin())
            ->putJson(self::FILES_URL."/{$file->id}", ['path' => $path])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'path' => 'The URL may only contain lowercase letters, numbers, hyphens and underscores, with "/" between folders.',
            ]);

        $this->assertSame('media/2026/12/photo.jpg', $file->fresh()->path);
        Storage::disk('public')->assertExists('media/2026/12/photo.jpg');
    }

    public function test_deleting_a_file_removes_its_record_and_the_stored_file(): void
    {
        $file = $this->uploadFile(UploadedFile::fake()->image('photo.jpg'));

        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->deleteJson(self::FILES_URL."/{$file->id}")
            ->assertNoContent();

        $this->assertModelMissing($file);
        Storage::disk('public')->assertMissing('media/2026/12/photo.jpg');
    }

    public function test_returns_403_when_an_editor_deletes_a_file(): void
    {
        $file = $this->uploadFile(UploadedFile::fake()->image('photo.jpg'));

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->deleteJson(self::FILES_URL."/{$file->id}")
            ->assertForbidden();

        $this->assertModelExists($file);
        Storage::disk('public')->assertExists('media/2026/12/photo.jpg');
    }
}
