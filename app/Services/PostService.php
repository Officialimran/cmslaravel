<?php

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\PostStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Admin;
use App\Models\Post;
use App\Services\Widgets\WidgetService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Post authoring rules.
 *
 * - Activating a post (making it visible on the website) requires the
 *   posts.publish permission; deactivating one does not.
 * - Body HTML is sanitized before it is stored.
 * - Widgets (built from widget types) are saved with the post when "widgets" is given.
 * - Thumbnail / cover images are stored on the configured media disk; a
 *   replaced or removed image is deleted only after the database update succeeds.
 */
class PostService
{
    /**
     * Image attributes managed by this service: column => [upload field, remove flag, directory].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const IMAGE_FIELDS = [
        'thumbnail_path' => ['thumbnail', 'remove_thumbnail', 'posts/thumbnails'],
        'cover_image_path' => ['cover_image', 'remove_cover_image', 'posts/covers'],
    ];

    public function __construct(
        private readonly ContentSanitizer $sanitizer,
        private readonly WidgetService $widgets,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Admin $author): Post
    {
        $status = PostStatus::from($data['status']);
        $this->ensureCanSetStatus($status, null, $author);

        $post = new Post($this->attributes($data, $status));
        $post->author()->associate($author);

        $this->persistWithImages($post, $data);

        return $post;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Post $post, array $data, Admin $actor): Post
    {
        $status = PostStatus::from($data['status']);
        $this->ensureCanSetStatus($status, $post->status, $actor);

        $post->fill($this->attributes($data, $status));

        $this->persistWithImages($post, $data);

        return $post;
    }

    /**
     * Store newly uploaded images, save the post, its categories and widgets, then delete images that
     * were replaced or removed. Categories / widgets are left untouched when "category_ids" / "widgets" is absent.
     * If saving fails, the new uploads are deleted so no orphaned files remain.
     *
     * @param  array<string, mixed>  $data
     */
    private function persistWithImages(Post $post, array $data): void
    {
        $stored = [];
        $obsolete = [];

        try {
            foreach (self::IMAGE_FIELDS as $column => [$field, $removeFlag, $directory]) {
                $upload = $data[$field] ?? null;
                $current = $post->getAttribute($column);

                if ($upload instanceof UploadedFile) {
                    $stored[] = $post->{$column} = MediaStorage::store($upload, $directory);
                    $obsolete[] = $current;
                } elseif (! empty($data[$removeFlag]) && $current) {
                    $post->{$column} = null;
                    $obsolete[] = $current;
                }
            }

            DB::transaction(function () use ($post, $data): void {
                $post->save();

                if (array_key_exists('category_ids', $data)) {
                    $post->categories()->sync($data['category_ids'] ?? []);
                }

                if (array_key_exists('widgets', $data)) {
                    $this->widgets->sync($post, $data['widgets'] ?? []);
                }
            });
        } catch (Throwable $exception) {
            $this->disk()->delete(array_filter($stored));

            throw $exception;
        }

        $this->disk()->delete(array_filter($obsolete));
    }

    private function ensureCanSetStatus(PostStatus $status, ?PostStatus $currentStatus, Admin $actor): void
    {
        $activates = $status === PostStatus::Active && $status !== $currentStatus;

        if ($activates && ! $actor->can(AdminPermission::PostsPublish->value)) {
            throw new ActionNotAllowedException('You do not have permission to activate posts.');
        }
    }

    /**
     * Fillable post attributes: sanitized body, and a default publish date of "now" when activating.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, PostStatus $status): array
    {
        $attributes = Arr::only($data, ['title', 'slug', 'excerpt', 'body', 'status', 'published_at']);
        $attributes['body'] = $this->sanitizer->sanitize((string) $attributes['body']);

        if ($status === PostStatus::Active && empty($attributes['published_at'])) {
            $attributes['published_at'] = now();
        }

        return $attributes;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('cms.media_disk'));
    }
}
