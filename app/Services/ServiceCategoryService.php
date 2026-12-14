<?php

namespace App\Services;

use App\Models\ServiceCategory;
use App\Services\Concerns\PersistsModelImages;
use Illuminate\Support\Arr;

class ServiceCategoryService
{
    use PersistsModelImages;

    /**
     * Image attributes managed by this service: column => [upload field, remove flag, directory].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const IMAGE_FIELDS = [
        'image_path' => ['image', 'remove_image', 'service-categories'],
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ServiceCategory
    {
        $category = new ServiceCategory($this->attributes($data));

        $this->saveWithImages($category, $data, self::IMAGE_FIELDS);

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ServiceCategory $category, array $data): ServiceCategory
    {
        $category->fill($this->attributes($data));

        $this->saveWithImages($category, $data, self::IMAGE_FIELDS);

        return $category;
    }

    public function delete(ServiceCategory $category): void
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
