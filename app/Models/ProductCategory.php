<?php

namespace App\Models;

use Database\Factories\ProductCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['parent_id', 'name', 'slug', 'description', 'meta_title', 'meta_keyword', 'meta_description', 'position', 'status'])]
class ProductCategory extends Model
{
    /** @use HasFactory<ProductCategoryFactory> */
    use HasFactory;

    /**
     * Columns a list may be sorted by (query value => column).
     *
     * @var array<string, string>
     */
    public const SORTABLE = [
        'name' => 'name',
        'position' => 'position',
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
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<ProductCategory, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('name');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_category_product')->withTimestamps();
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->mediaUrl($this->image_path));
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function iconUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->mediaUrl($this->icon_path));
    }

    private function mediaUrl(?string $path): ?string
    {
        return $path ? Storage::disk(config('cms.media_disk'))->url($path) : null;
    }

    /**
     * Ids of this category and every category below it, resolved with one query.
     *
     * @return list<int>
     */
    public function selfAndDescendantIds(): array
    {
        $childrenByParent = self::query()->whereNotNull('parent_id')->pluck('parent_id', 'id')->groupBy(fn (int $parentId) => $parentId, true);
        $ids = [$this->id];

        for ($i = 0; $i < count($ids); $i++) {
            foreach (array_keys($childrenByParent->get($ids[$i])?->all() ?? []) as $childId) {
                $ids[] = $childId;
            }
        }

        return $ids;
    }

    /**
     * All categories as a flat, depth-first list with a "depth" for indented selects.
     *
     * @return list<array{id: int, name: string, parent_id: int|null, depth: int}>
     */
    public static function treeOptions(): array
    {
        /** @var Collection<int, ProductCategory> $categories */
        $categories = self::query()->orderBy('position')->orderBy('name')->get(['id', 'name', 'parent_id']);
        $byParent = $categories->groupBy(fn (ProductCategory $category) => $category->parent_id ?? 0);
        $options = [];

        $walk = function (int $parentId, int $depth) use (&$walk, &$options, $byParent): void {
            foreach ($byParent->get($parentId, []) as $category) {
                $options[] = ['id' => $category->id, 'name' => $category->name, 'parent_id' => $category->parent_id, 'depth' => $depth];
                $walk($category->id, $depth + 1);
            }
        };

        $walk(0, 0);

        return $options;
    }

    /**
     * @param  Builder<ProductCategory>  $query
     * @param  array{search?: mixed, status?: mixed, parent_id?: mixed}  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));
        $parent = $filters['parent_id'] ?? '';

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(
                fn (Builder $query) => $query->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"),
            ))
            ->when(in_array($filters['status'] ?? null, ['0', '1', 0, 1], true), fn (Builder $query) => $query->where('status', (int) $filters['status']))
            ->when($parent === 'root', fn (Builder $query) => $query->whereNull('parent_id'))
            ->when(ctype_digit((string) $parent), fn (Builder $query) => $query->where('parent_id', (int) $parent));
    }

    /**
     * @param  Builder<ProductCategory>  $query
     */
    #[Scope]
    protected function sorted(Builder $query, mixed $sort, string $default = 'name'): void
    {
        $sort = is_string($sort) && isset(self::SORTABLE[ltrim($sort, '-')]) ? $sort : $default;

        $query->orderBy(self::SORTABLE[ltrim($sort, '-')], str_starts_with($sort, '-') ? 'desc' : 'asc')->orderBy('id');
    }

    /**
     * @param  Builder<ProductCategory>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', 1);
    }
}
