<?php

namespace App\Models;

use App\Enums\BlogStatus;
use Database\Factories\BlogCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'slug', 'description', 'status'])]
class BlogCategory extends Model
{
    /** @use HasFactory<BlogCategoryFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => BlogStatus::class,
        ];
    }

    /**
     * @return BelongsToMany<Blog, $this>
     */
    public function blogs(): BelongsToMany
    {
        return $this->belongsToMany(Blog::class, 'blog_category_blog')->withTimestamps();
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
     * Blog category list filters shared by the API and the admin panel.
     *
     * @param  Builder<BlogCategory>  $query
     * @param  array{search?: string|null, status?: string|null}  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where('name', 'like', "%{$search}%"))
            ->when(BlogStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, BlogStatus $status) => $query->where('status', $status));
    }

    /**
     * Only categories shown on the website.
     *
     * @param  Builder<BlogCategory>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', BlogStatus::Active);
    }
}
