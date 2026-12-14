<?php

namespace App\Services\Concerns;

use App\Services\MediaStorage;
use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Saves a model together with its uploaded images on the configured media disk.
 */
trait PersistsModelImages
{
    /**
     * Store newly uploaded images, save the model (and run $afterSave) in one
     * database transaction, then delete images that were replaced or removed.
     * If saving fails, the new uploads are deleted so no orphaned files remain.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array{0: string, 1: string, 2: string}>  $imageFields  column => [upload field, remove flag, directory]
     * @param  (Closure(): void)|null  $afterSave  Extra writes that must commit or roll back with the model.
     */
    protected function saveWithImages(Model $model, array $data, array $imageFields, ?Closure $afterSave = null): void
    {
        $stored = [];
        $obsolete = [];

        try {
            foreach ($imageFields as $column => [$field, $removeFlag, $directory]) {
                $upload = $data[$field] ?? null;
                $current = $model->getAttribute($column);

                if ($upload instanceof UploadedFile) {
                    $stored[] = $model->{$column} = MediaStorage::store($upload, $directory);
                    $obsolete[] = $current;
                } elseif (! empty($data[$removeFlag]) && $current) {
                    $model->{$column} = null;
                    $obsolete[] = $current;
                }
            }

            DB::transaction(function () use ($model, $afterSave): void {
                $model->save();

                if ($afterSave !== null) {
                    $afterSave();
                }
            });
        } catch (Throwable $exception) {
            $this->mediaDisk()->delete(array_filter($stored));

            throw $exception;
        }

        $this->mediaDisk()->delete(array_filter($obsolete));
    }

    protected function mediaDisk(): Filesystem
    {
        return Storage::disk(config('cms.media_disk'));
    }
}
