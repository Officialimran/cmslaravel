<?php

namespace App\Services;

use App\Models\ProductCategory;
use App\Services\Concerns\PersistsModelImages;
use Illuminate\Support\Arr;

/**
 * Product category authoring. Deleting a category moves its children to the top level
 * (parent_id is nulled by the foreign key) and removes it from its products.
 */
class ProductCategoryService
{
    use PersistsModelImages;

    /**
     * Image attributes managed by this service: column => [upload field, remove flag, directory].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const IMAGE_FIELDS = [
        'image_path' => ['image', 'remove_image', 'product-categories'],
        'icon_path' => ['icon', 'remove_icon', 'product-categories/icons'],
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ProductCategory
    {
        $category = new ProductCategory($this->attributes($data));

        $this->saveWithImages($category, $data, self::IMAGE_FIELDS);

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ProductCategory $category, array $data): ProductCategory
    {
        $category->fill($this->attributes($data));

        $this->saveWithImages($category, $data, self::IMAGE_FIELDS);

        return $category;
    }

    public function delete(ProductCategory $category): void
    {
        $paths = array_filter([$category->image_path, $category->icon_path]);

        $category->delete();

        $this->mediaDisk()->delete($paths);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $attributes = Arr::only($data, ['parent_id', 'name', 'slug', 'description', 'meta_title', 'meta_keyword', 'meta_description', 'position', 'status']);
        $attributes['position'] ??= 0;

        return $attributes;
    }
}
