<?php

namespace App\Services;

use App\Enums\BlogStatus;
use App\Models\Admin;
use App\Models\Blog;
use App\Services\Concerns\PersistsModelImages;
use App\Services\Widgets\WidgetService;
use Illuminate\Support\Arr;

/**
 * Blog authoring rules.
 *
 * - Content HTML is sanitized before it is stored.
 * - A blog, its category assignments and its widgets are saved in one database transaction.
 * - An active blog without a publish date is published "now".
 * - Thumbnail / cover images are stored on the configured media disk; a
 *   replaced or removed image is deleted only after the database update succeeds.
 */
class BlogService
{
    use PersistsModelImages;

    /**
     * Image attributes managed by this service: column => [upload field, remove flag, directory].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const IMAGE_FIELDS = [
        'thumbnail_path' => ['thumbnail', 'remove_thumbnail', 'blogs/thumbnails'],
        'cover_path' => ['cover', 'remove_cover', 'blogs/covers'],
    ];

    public function __construct(
        private readonly ContentSanitizer $sanitizer,
        private readonly WidgetService $widgets,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Admin $author): Blog
    {
        $blog = new Blog($this->attributes($data) + array_fill_keys(Blog::FLAGS, false));
        $blog->author()->associate($author);

        $this->persist($blog, $data);

        return $blog;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Blog $blog, array $data): Blog
    {
        $blog->fill($this->attributes($data, $blog));

        $this->persist($blog, $data);

        return $blog;
    }

    /**
     * Soft-delete the blog. Its images and category assignments are kept so it can be restored.
     */
    public function delete(Blog $blog): void
    {
        $blog->delete();
    }

    /**
     * Save the blog, its images, categories and widgets together. Categories / widgets are
     * left untouched when "category_ids" / "widgets" is absent; sync() adds and removes
     * only what changed and can never create a duplicate assignment.
     *
     * @param  array<string, mixed>  $data
     */
    private function persist(Blog $blog, array $data): void
    {
        $this->saveWithImages($blog, $data, self::IMAGE_FIELDS, function () use ($blog, $data): void {
            if (array_key_exists('category_ids', $data)) {
                $blog->categories()->sync(array_unique($data['category_ids'] ?? []));
            }

            if (array_key_exists('widgets', $data)) {
                $this->widgets->sync($blog, $data['widgets'] ?? []);
            }
        });
    }

    /**
     * Fillable blog attributes: sanitized content, and a default publish date of "now" when an
     * active blog has none (an existing date is kept when the request does not send one).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?Blog $blog = null): array
    {
        $attributes = Arr::only($data, [
            'title', 'subheading', 'slug', 'excerpt', 'content', 'published_at',
            'is_featured', 'is_trending', 'is_home', 'status',
        ]);
        $attributes['content'] = $this->sanitizer->sanitize((string) $attributes['content']);

        $hasPublishDate = array_key_exists('published_at', $attributes)
            ? filled($attributes['published_at'])
            : $blog?->published_at !== null;

        if (BlogStatus::from($attributes['status']) === BlogStatus::Active && ! $hasPublishDate) {
            $attributes['published_at'] = now();
        }

        return $attributes;
    }
}
