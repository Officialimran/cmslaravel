<?php

namespace App\Services;

use App\Models\Brand;
use App\Services\Concerns\PersistsModelImages;
use Illuminate\Support\Arr;

/**
 * Brand authoring. Deleting a brand detaches it from its products (brand_id is nulled).
 */
class BrandService
{
    use PersistsModelImages;

    /**
     * Image attributes managed by this service: column => [upload field, remove flag, directory].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const IMAGE_FIELDS = [
        'logo_path' => ['logo', 'remove_logo', 'brands'],
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Brand
    {
        $brand = new Brand($this->attributes($data));

        $this->saveWithImages($brand, $data, self::IMAGE_FIELDS);

        return $brand;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Brand $brand, array $data): Brand
    {
        $brand->fill($this->attributes($data));

        $this->saveWithImages($brand, $data, self::IMAGE_FIELDS);

        return $brand;
    }

    public function delete(Brand $brand): void
    {
        $logoPath = $brand->logo_path;

        $brand->delete();

        if ($logoPath) {
            $this->mediaDisk()->delete($logoPath);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return Arr::only($data, ['name', 'slug', 'description', 'website_url', 'meta_title', 'meta_keyword', 'meta_description', 'status']);
    }
}
