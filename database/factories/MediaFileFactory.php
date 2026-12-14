<?php

namespace Database\Factories;

use App\Enums\MediaType;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates the database record only; a test that needs the file itself on the
 * disk uploads it through the endpoint or writes it to the faked disk.
 *
 * @extends Factory<MediaFile>
 */
class MediaFileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $basename = fake()->unique()->slug(2);

        return [
            'folder_id' => null,
            'admin_id' => null,
            'name' => $basename,
            'disk' => config('cms.media_disk'),
            'path' => config('media-library.directory')."/2026/12/{$basename}.jpg",
            'filename' => "{$basename}.jpg",
            'extension' => 'jpg',
            'mime_type' => 'image/jpeg',
            'type' => MediaType::Image,
            'size' => fake()->numberBetween(10_000, 900_000),
            'width' => 1200,
            'height' => 800,
        ];
    }

    /**
     * A PDF document instead of an image.
     */
    public function pdf(): static
    {
        return $this->state(function (array $attributes): array {
            $filename = pathinfo($attributes['filename'], PATHINFO_FILENAME).'.pdf';

            return [
                'path' => dirname($attributes['path']).'/'.$filename,
                'filename' => $filename,
                'extension' => 'pdf',
                'mime_type' => 'application/pdf',
                'type' => MediaType::Pdf,
                'width' => null,
                'height' => null,
            ];
        });
    }

    /**
     * Place the file in a folder.
     */
    public function inFolder(MediaFolder $folder): static
    {
        return $this->state(fn (array $attributes) => [
            'folder_id' => $folder->id,
        ]);
    }
}
