<?php

namespace App\Services;

use App\Enums\MediaType;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Media Library rules.
 *
 * - Files are stored on the media disk under "{root}/{year}/{month}/{name}.{ext}".
 *   The name is made URL-safe and an existing file is never overwritten
 *   ("report.pdf", "report-2.pdf", ...).
 * - Folders are purely organisational: moving a file or renaming a folder never
 *   changes a file's URL, so links already placed in content keep working.
 *   A URL only changes when an admin edits it explicitly, and it always stays
 *   inside the library root with its original extension.
 * - Deleting a folder never deletes files: they move up to the parent folder.
 */
class MediaLibraryService
{
    private const MAX_BASENAME_LENGTH = 100;

    /**
     * Root directory of the library on the media disk.
     */
    public static function root(): string
    {
        return trim((string) config('media-library.directory'), '/');
    }

    /**
     * Disk path for a library-relative path without extension ("brochures/profile" + "pdf").
     */
    public static function fullPath(string $relativePath, string $extension): string
    {
        return self::root().'/'.trim($relativePath, '/').'.'.$extension;
    }

    /**
     * The editable part of a file's path: relative to the library root, without the extension.
     */
    public static function relativePath(MediaFile $file): string
    {
        return Str::of($file->path)->chopStart(self::root().'/')->chopEnd('.'.$file->extension)->toString();
    }

    /**
     * Store a validated upload and record it in the library.
     */
    public function upload(UploadedFile $upload, ?int $folderId, ?Admin $uploader): MediaFile
    {
        $extension = Str::lower($upload->getClientOriginalExtension());
        $type = MediaType::forExtension($extension)
            ?? throw new InvalidArgumentException("Files with the extension [{$extension}] are not allowed in the media library.");

        $originalName = trim(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME));
        $basename = Str::limit(Str::slug($originalName), self::MAX_BASENAME_LENGTH, '') ?: 'file';
        $dimensions = $type === MediaType::Image ? $upload->dimensions() : null;

        $file = $this->reservePath(self::root().'/'.now()->format('Y/m'), $basename, $extension, [
            'folder_id' => $folderId,
            'admin_id' => $uploader?->getKey(),
            'name' => Str::limit($originalName, 255, '') ?: $basename,
            'extension' => $extension,
            'mime_type' => (string) $upload->getMimeType(),
            'type' => $type,
            'size' => (int) $upload->getSize(),
            'width' => $dimensions[0] ?? null,
            'height' => $dimensions[1] ?? null,
        ]);

        try {
            if ($upload->storeAs(dirname($file->path), $file->filename, ['disk' => $file->disk]) === false) {
                throw new RuntimeException('The uploaded file could not be written to the media disk.');
            }
        } catch (Throwable $exception) {
            $file->delete();

            throw $exception;
        }

        return $file;
    }

    /**
     * Rename, move to another folder and/or change the URL of a file.
     *
     * @param  array{name?: string, folder_id?: int|null, path?: string}  $data  `path` is library-relative, without extension.
     */
    public function update(MediaFile $file, array $data): MediaFile
    {
        $file->fill(Arr::only($data, ['name', 'folder_id']));

        $currentPath = $file->path;
        $newPath = isset($data['path']) ? self::fullPath($data['path'], $file->extension) : $currentPath;

        if ($newPath === $currentPath) {
            $file->save();

            return $file;
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->move($currentPath, $newPath)) {
            throw new RuntimeException('The file could not be moved to its new URL.');
        }

        try {
            $file->fill(['path' => $newPath, 'filename' => basename($newPath)])->save();
        } catch (Throwable $exception) {
            $disk->move($newPath, $currentPath);

            throw $exception;
        }

        return $file;
    }

    /**
     * Remove the file from the library and from the disk.
     */
    public function delete(MediaFile $file): void
    {
        $file->delete();

        Storage::disk($file->disk)->delete($file->path);
    }

    /**
     * Delete a folder with its subfolders. Files inside any of them move to the
     * deleted folder's parent (the library root for a top-level folder).
     */
    public function deleteFolder(MediaFolder $folder): void
    {
        DB::transaction(function () use ($folder): void {
            MediaFile::query()
                ->whereIn('folder_id', [$folder->id, ...$this->descendantIds($folder)])
                ->update(['folder_id' => $folder->parent_id]);

            $folder->delete();
        });
    }

    /**
     * Ids of every folder nested (at any depth) inside the given folder.
     *
     * @return list<int>
     */
    public function descendantIds(MediaFolder $folder): array
    {
        $childrenByParent = MediaFolder::query()
            ->whereNotNull('parent_id')
            ->get(['id', 'parent_id'])
            ->groupBy('parent_id');

        $descendants = [];
        $queue = [$folder->id];

        while ($queue !== []) {
            $parentId = array_shift($queue);

            foreach ($childrenByParent->get($parentId, []) as $child) {
                $descendants[] = $child->id;
                $queue[] = $child->id;
            }
        }

        return $descendants;
    }

    /**
     * Whether a disk path is already taken by a library record or a file on the disk.
     */
    public function pathIsTaken(string $diskName, string $path): bool
    {
        return MediaFile::query()->where('disk', $diskName)->where('path', $path)->exists()
            || Storage::disk($diskName)->exists($path);
    }

    /**
     * Create the library record under the first free "{basename}[-n].{extension}" path.
     *
     * The record is inserted before the file is written: the unique index on
     * (disk, path) makes the reservation atomic, so two simultaneous uploads of
     * the same filename can never end up sharing — or overwriting — one file.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function reservePath(string $directory, string $basename, string $extension, array $attributes): MediaFile
    {
        $diskName = (string) config('cms.media_disk');

        for ($suffix = 1; $suffix <= 1000; $suffix++) {
            $filename = ($suffix === 1 ? $basename : "{$basename}-{$suffix}").".{$extension}";
            $path = "{$directory}/{$filename}";

            if ($this->pathIsTaken($diskName, $path)) {
                continue;
            }

            try {
                return MediaFile::create([...$attributes, 'disk' => $diskName, 'path' => $path, 'filename' => $filename]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new RuntimeException("No free filename could be found for [{$basename}.{$extension}].");
    }
}
