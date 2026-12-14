<?php

namespace App\Models;

use App\Enums\PostStatus;
use App\Models\Concerns\HasWidgets;
use App\Observers\NavigationContentObserver;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

#[Fillable(['title', 'slug', 'excerpt', 'body', 'status', 'published_at'])]
#[ObservedBy(NavigationContentObserver::class)]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, HasWidgets, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'published_at' => 'datetime',
        ];
    }

    /**
     * The admin who authored the post.
     *
     * @return BelongsTo<Admin, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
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
    protected function coverImageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->mediaUrl($this->cover_image_path));
    }

    private function mediaUrl(?string $path): ?string
    {
        return $path ? Storage::disk(config('cms.media_disk'))->url($path) : null;
    }

    /**
     * Post list filters shared by the API and the admin panel.
     *
     * @param  Builder<Post>  $query
     * @param  array{search?: string|null, status?: string|null, category_id?: int|string|null}  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where('title', 'like', "%{$search}%"))
            ->when(PostStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, PostStatus $status) => $query->where('status', $status))
            ->when((int) ($filters['category_id'] ?? 0), fn (Builder $query, int $categoryId) => $query->whereRelation('categories', 'categories.id', $categoryId));
    }

    /**
     * Only posts that are active and whose publish date has passed.
     *
     * @param  Builder<Post>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', PostStatus::Active)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }
}
