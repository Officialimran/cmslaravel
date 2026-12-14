<?php

namespace App\Models;

use App\Enums\PageStatus;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A website page.
 */
#[Fillable(['title', 'slug', 'excerpt', 'status', 'published_at'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Columns a list may be sorted by (query value => column).
     *
     * @var array<string, string>
     */
    public const SORTABLE = [
        'id' => 'id',
        'title' => 'title',
        'published_at' => 'published_at',
        'updated_at' => 'updated_at',
    ];

    /**
     * Query parameters understood by the filter scope.
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'status'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => PageStatus::class,
            'published_at' => 'datetime',
        ];
    }

    /**
     * The admin who created the page.
     *
     * @return BelongsTo<Admin, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    /**
     * - search: part of the title or slug
     * - status: active | inactive
     *
     * @param  Builder<Page>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(
                fn (Builder $query) => $query->where('title', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"),
            ))
            ->when(PageStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, PageStatus $status) => $query->where('status', $status));
    }

    /**
     * Order by a whitelisted column: "title" ascending, "-title" descending.
     *
     * @param  Builder<Page>  $query
     */
    #[Scope]
    protected function sorted(Builder $query, mixed $sort, string $default = '-id'): void
    {
        $sort = is_string($sort) && array_key_exists(ltrim($sort, '-'), self::SORTABLE) ? $sort : $default;
        $column = self::SORTABLE[ltrim($sort, '-')];

        $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');

        if ($column !== 'id') {
            $query->orderBy('id', 'desc');
        }
    }

    /**
     * Only pages that are active and whose publish date has passed.
     *
     * @param  Builder<Page>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', PageStatus::Active)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }
}
