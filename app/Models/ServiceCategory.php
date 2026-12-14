<?php

namespace App\Models;

use Database\Factories\ServiceCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'slug', 'description', 'status'])]
class ServiceCategory extends Model
{
    /** @use HasFactory<ServiceCategoryFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
        ];
    }

    /**
     * @return BelongsToMany<Service, $this>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_category_service')->withTimestamps();
    }

    /**
     * Public URL of the category image.
     *
     * @return Attribute<string|null, never>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->image_path
            ? Storage::disk(config('cms.media_disk'))->url($this->image_path)
            : null);
    }

    /**
     * Service category list filters shared by the API and the admin panel.
     *
     * @param  Builder<ServiceCategory>  $query
     * @param  array{search?: string|null, status?: int|string|null}  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where('name', 'like', "%{$search}%"))
            ->when(in_array($filters['status'] ?? null, ['0', '1', 0, 1], true), fn (Builder $query) => $query->where('status', (int) $filters['status']));
    }

    /**
     * Only categories shown on the website.
     *
     * @param  Builder<ServiceCategory>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', 1);
    }
}
