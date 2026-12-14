<?php

namespace App\Models;

use App\Enums\MediaType;
use Database\Factories\MediaFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file of the Media Library. `name` is the editable display name; `path` is
 * where the file lives on `disk` and therefore what its public URL is built from.
 */
#[Fillable(['folder_id', 'admin_id', 'name', 'disk', 'path', 'filename', 'extension', 'mime_type', 'type', 'size', 'width', 'height'])]
class MediaFile extends Model
{
    /** @use HasFactory<MediaFileFactory> */
    use HasFactory;

    /**
     * Sort orders accepted by the list filter.
     *
     * @var list<string>
     */
    public const SORTS = ['newest', 'oldest', 'name', 'largest'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MediaFolder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'folder_id');
    }

    /**
     * The admin who uploaded the file.
     *
     * @return BelongsTo<Admin, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    /**
     * Public URL of the file.
     *
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => Storage::disk($this->disk)->url($this->path));
    }

    /**
     * File list filters shared by the API and the admin panel.
     *
     * - search: matches the display name or the stored filename, in every folder.
     * - folder: "root" for files outside any folder, or a folder id; omitted for all files.
     *
     * @param  Builder<MediaFile>  $query
     * @param  array{search?: string|null, type?: string|null, folder?: int|string|null, sort?: string|null}  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $folder = (string) ($filters['folder'] ?? '');

        $query
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.addcslashes($search, '\\%_').'%';

                $query->where(fn (Builder $query) => $query->whereLike('name', $term)->orWhereLike('filename', $term));
            })
            ->when(MediaType::tryFrom((string) ($filters['type'] ?? '')), fn (Builder $query, MediaType $type) => $query->where('type', $type))
            ->when($folder === 'root', fn (Builder $query) => $query->whereNull('folder_id'))
            ->when(ctype_digit($folder), fn (Builder $query) => $query->where('folder_id', (int) $folder));

        match ($filters['sort'] ?? null) {
            'oldest' => $query->orderBy('id'),
            'name' => $query->orderBy('name')->orderBy('id'),
            'largest' => $query->orderByDesc('size')->orderByDesc('id'),
            default => $query->orderByDesc('id'),
        };
    }
}
