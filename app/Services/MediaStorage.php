<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores uploaded images on the configured media disk under their original filename.
 *
 * - The name is made URL-safe ("Silo London.JPG" becomes "silo-london.jpg").
 * - An existing file is never overwritten: a numeric suffix is added instead
 *   ("london.jpg", "london-2.jpg", ...), so two records never share one file.
 * - The extension is kept only when it is a known image extension; otherwise
 *   it is derived from the file's real content.
 */
class MediaStorage
{
    /**
     * Extensions accepted as-is from the uploaded filename.
     *
     * @var list<string>
     */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'ico'];

    private const MAX_NAME_LENGTH = 100;

    /**
     * Store the upload in the directory and return its path on the media disk.
     */
    public static function store(UploadedFile $file, string $directory): string
    {
        $disk = Storage::disk(config('cms.media_disk'));
        $directory = trim($directory, '/');

        $name = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), self::MAX_NAME_LENGTH, '') ?: 'image';
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, self::IMAGE_EXTENSIONS, true)) {
            $extension = $file->extension();
        }

        $filename = "{$name}.{$extension}";

        for ($suffix = 2; $disk->exists("{$directory}/{$filename}"); $suffix++) {
            $filename = "{$name}-{$suffix}.{$extension}";
        }

        return $file->storeAs($directory, $filename, ['disk' => config('cms.media_disk')]);
    }
}
