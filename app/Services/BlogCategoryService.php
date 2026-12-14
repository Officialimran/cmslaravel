<?php

namespace App\Services;

use App\Models\BlogCategory;
use App\Services\Concerns\PersistsModelImages;
use Illuminate\Support\Arr;

/**
 * Blog category rules.
 *
 * - The category image is stored on the configured media disk; a replaced or
 *   removed image is deleted only after the database update succeeds.
 * - Deleting a category detaches it from its blogs (pivot rows cascade) and
 *   removes its image.
 */
class BlogCategoryService
{
    use PersistsModelImages;

    /**
     * Image attributes managed by this service: column => [upload field, remove flag, directory].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const IMAGE_FIELDS = [
        'image_path' => ['image', 'remove_image', 'blog-categories'],
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): BlogCategory
    {
        $category = new BlogCategory($this->attributes($data));

        $this->saveWithImages($category, $data, self::IMAGE_FIELDS);

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(BlogCategory $category, array $data): BlogCategory
    {
        $category->fill($this->attributes($data));

        $this->saveWithImages($category, $data, self::IMAGE_FIELDS);

        return $category;
    }

    public function delete(BlogCategory $category): void
    {
        $imagePath = $category->image_path;

        $category->delete();

        if ($imagePath) {
            $this->mediaDisk()->delete($imagePath);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return Arr::only($data, ['name', 'slug', 'description', 'status']);
    }
}
