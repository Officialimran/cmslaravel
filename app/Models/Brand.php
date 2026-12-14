<?php

namespace App\Models;

use Database\Factories\BrandFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'slug', 'description', 'website_url', 'meta_title', 'meta_keyword', 'meta_description', 'status'])]
class Brand extends Model
{
    /** @use HasFactory<BrandFactory> */
    use HasFactory;

    /**
     * Columns a list may be sorted by (query value => column).
     *
     * @var array<string, string>
     */
    public const SORTABLE = [
        'name' => 'name',
        'created_at' => 'created_at',
        'products_count' => 'products_count',
    ];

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
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Public URL of the brand logo.
     *
     * @return Attribute<string|null, never>
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->logo_path
            ? Storage::disk(config('cms.media_disk'))->url($this->logo_path)
            : null);
    }

    /**
     * @param  Builder<Brand>  $query
     * @param  array{search?: mixed, status?: mixed}  $filters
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
     * Order by a whitelisted column: "name" ascending, "-name" descending.
     *
     * @param  Builder<Brand>  $query
     */
    #[Scope]
    protected function sorted(Builder $query, mixed $sort, string $default = 'name'): void
    {
        $sort = is_string($sort) && isset(self::SORTABLE[ltrim($sort, '-')]) ? $sort : $default;

        $query->orderBy(self::SORTABLE[ltrim($sort, '-')], str_starts_with($sort, '-') ? 'desc' : 'asc')->orderBy('id');
    }

    /**
     * @param  Builder<Brand>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', 1);
    }
}
