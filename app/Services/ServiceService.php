<?php

namespace App\Services;

use App\Enums\ServiceStatus;
use App\Models\Admin;
use App\Models\Service;
use App\Services\Concerns\PersistsModelImages;
use App\Services\Widgets\WidgetService;
use Illuminate\Support\Arr;

/**
 * Service authoring rules.
 *
 * - Content HTML is sanitized before it is stored.
 * - A service, its category assignments and its widgets are saved in one database transaction.
 * - An active Service without a publish date is published "now".
 * - Thumbnail / cover images are stored on the configured media disk; a
 *   replaced or removed image is deleted only after the database update succeeds.
 */
class ServiceService
{
    use PersistsModelImages;

    /**
     * Image attributes managed by this service: column => [upload field, remove flag, directory].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const IMAGE_FIELDS = [
        'thumbnail_path' => ['thumbnail', 'remove_thumbnail', 'services/thumbnails'],
        'cover_path' => ['cover', 'remove_cover', 'services/covers'],
    ];

    public function __construct(
        private readonly ContentSanitizer $sanitizer,
        private readonly WidgetService $widgets,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Admin $author): Service
    {
        $service = new Service($this->attributes($data) + array_fill_keys(Service::FLAGS, false));
        $service->author()->associate($author);

        $this->persist($service, $data);

        return $service;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Service $service, array $data): Service
    {
        $service->fill($this->attributes($data, $service));

        $this->persist($service, $data);

        return $service;
    }

    /**
     * Soft-delete the service. Its images and category assignments are kept so it can be restored.
     */
    public function delete(Service $service): void
    {
        $service->delete();
    }

    /**
     * Save the service, its images, categories and widgets together. Categories / widgets are
     * left untouched when "category_ids" / "widgets" is absent; sync() adds and removes
     * only what changed and can never create a duplicate assignment.
     *
     * @param  array<string, mixed>  $data
     */
    private function persist(Service $service, array $data): void
    {
        $this->saveWithImages($service, $data, self::IMAGE_FIELDS, function () use ($service, $data): void {
            if (array_key_exists('category_ids', $data)) {
                $service->categories()->sync(array_unique($data['category_ids'] ?? []));
            }

            if (array_key_exists('widgets', $data)) {
                $this->widgets->sync($service, $data['widgets'] ?? []);
            }
        });
    }

    /**
     * Fillable service attributes: sanitized content, and a default publish date of "now" when an
     * active service has none (an existing date is kept when the request does not send one).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?Service $service = null): array
    {
        $attributes = Arr::only($data, [
            'title', 'subheading', 'slug', 'excerpt', 'content', 'published_at',
            'is_featured', 'is_trending', 'is_home', 'status',
        ]);
        $attributes['content'] = $this->sanitizer->sanitize((string) $attributes['content']);

        $hasPublishDate = array_key_exists('published_at', $attributes)
            ? filled($attributes['published_at'])
            : $service?->published_at !== null;

        if (ServiceStatus::from($attributes['status']) === ServiceStatus::Active && ! $hasPublishDate) {
            $attributes['published_at'] = now();
        }

        return $attributes;
    }
}
