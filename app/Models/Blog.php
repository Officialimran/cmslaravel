<?php

namespace App\Models;

use App\Enums\BlogStatus;
use App\Models\Concerns\HasWidgets;
use Database\Factories\BlogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Throwable;

#[Fillable(['title', 'subheading', 'slug', 'excerpt', 'content', 'published_at', 'is_featured', 'is_trending', 'is_home', 'status'])]
class Blog extends Model
{
    /** @use HasFactory<BlogFactory> */
    use HasFactory, HasWidgets, SoftDeletes;

    /**
     * Columns a list may be sorted by (query value => column).
     *
     * @var array<string, string>
     */
    public const SORTABLE = [
        'id' => 'id',
        'title' => 'title',
        'published_at' => 'published_at',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    /**
     * Query parameters understood by the filter scope.
     *
     * @var list<string>
     */
    public const FILTERS = [
        'search', 'status', 'category_id', 'category',
        'is_featured', 'is_trending', 'is_home',
        'published_from', 'published_to',
    ];

    /**
     * Boolean placement flags that can be filtered on.
     *
     * @var list<string>
     */
    public const FLAGS = ['is_featured', 'is_trending', 'is_home'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => BlogStatus::class,
            'published_at' => 'datetime',
            'is_featured' => 'boolean',
            'is_trending' => 'boolean',
            'is_home' => 'boolean',
        ];
    }

    /**
     * The admin who authored the blog.
     *
     * @return BelongsTo<Admin, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    /**
     * @return BelongsToMany<BlogCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(BlogCategory::class, 'blog_category_blog')->withTimestamps();
    }

    /**
     * Public URL of the thumbnail (list/card image).
     *
     * @return Attribute<string|null, never>
     */
    protected function thumbnailUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->mediaUrl($this->thumbnail_path));
    }

    /**
     * Public URL of the cover (hero/banner image).
     *
     * @return Attribute<string|null, never>
     */
    protected function coverUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->mediaUrl($this->cover_path));
    }

    private function mediaUrl(?string $path): ?string
    {
        return $path ? Storage::disk(config('cms.media_disk'))->url($path) : null;
    }

    /**
     * Blog list filters shared by the API and the admin panel. Unknown or
     * malformed values are ignored rather than rejected.
     *
     * - search: part of the title
     * - status: active | inactive
     * - category_id / category: a blog category id / slug
     * - is_featured, is_trending, is_home: 1 | 0
     * - published_from, published_to: inclusive date range on the publish date
     *
     * @param  Builder<Blog>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where('title', 'like', "%{$search}%"))
            ->when(BlogStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, BlogStatus $status) => $query->where('status', $status))
            ->when((int) ($filters['category_id'] ?? 0), fn (Builder $query, int $categoryId) => $query->whereRelation('categories', 'blog_categories.id', $categoryId))
            ->when(trim((string) ($filters['category'] ?? '')), fn (Builder $query, string $slug) => $query->whereRelation('categories', 'blog_categories.slug', $slug))
            ->when(self::parseDate($filters['published_from'] ?? null), fn (Builder $query, Carbon $date) => $query->where('published_at', '>=', $date->startOfDay()))
            ->when(self::parseDate($filters['published_to'] ?? null), fn (Builder $query, Carbon $date) => $query->where('published_at', '<=', $date->endOfDay()));

        foreach (self::FLAGS as $flag) {
            $value = filter_var($filters[$flag] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($value !== null && filled($filters[$flag] ?? null)) {
                $query->where($flag, $value);
            }
        }
    }

    /**
     * Order by a whitelisted column: "title" ascending, "-title" descending.
     * Falls back to the given default when the value is missing or not sortable.
     *
     * @param  Builder<Blog>  $query
     */
    #[Scope]
    protected function sorted(Builder $query, mixed $sort, string $default = '-id'): void
    {
        $sort = is_string($sort) ? $sort : '';
        $column = self::SORTABLE[ltrim($sort, '-')] ?? null;

        if ($column === null) {
            $sort = $default;
            $column = self::SORTABLE[ltrim($default, '-')];
        }

        $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');

        if ($column !== 'id') {
            $query->orderBy('id', 'desc');
        }
    }

    /**
     * Only blogs that are active and whose publish date has passed.
     *
     * @param  Builder<Blog>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', BlogStatus::Active)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    private static function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
