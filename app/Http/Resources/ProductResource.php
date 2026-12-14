<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductCategory;
use App\Models\ProductImage;
use App\Models\ProductTag;
use App\Models\ProductVariation;
use App\Services\Pricing\PriceBreakdown;
use App\Services\Pricing\PricingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Products for the admin panel, the admin API and the storefront API. Every price shown is
 * calculated by the PricingService; cost price, raw discount settings and authoring details are
 * only exposed to admins.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pricing = app(PricingService::class);
        $isAdmin = $request->routeIs('admin.*', 'api.v1.admin.*');
        $isAdminList = $request->routeIs('admin.products.index');
        $activeDiscount = $pricing->activeDiscount($this->resource);
        $range = $pricing->priceRange($this->resource);

        if ($this->relationLoaded('variations')) {
            $this->variations->each(fn (ProductVariation $variation) => $variation->setRelation('product', $this->resource));
        }

        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'slug' => $this->slug,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'short_description' => $this->when(! $isAdminList, fn () => $this->short_description),
            'description' => $this->when(! $isAdminList, fn () => $this->description),
            'featured_image_url' => $this->featured_image_url,
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn (ProductImage $image): array => [
                'id' => $image->id,
                'url' => $image->url,
            ])->all()),
            'is_featured' => $this->is_featured,
            'status' => $this->status,

            'brand' => $this->whenLoaded('brand', fn () => $this->brand ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
                'logo_url' => $this->brand->logo_url,
            ] : null),
            'brand_id' => $this->when($isAdmin, $this->brand_id),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn (ProductCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ])->all()),
            'category_ids' => $this->when($isAdmin, fn () => $this->whenLoaded('categories', fn () => $this->categories->modelKeys())),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->map(fn (ProductTag $tag): string => $tag->name)->all()),
            'specifications' => $this->whenLoaded('specifications', fn () => $this->specifications->map(fn (ProductAttribute $attribute): array => [
                'name' => $attribute->name,
                'value' => $attribute->value,
            ])->all()),
            'related' => $this->whenLoaded('related', fn () => $this->related->map(fn (Product $related): array => [
                'id' => $related->id,
                'name' => $related->name,
                'slug' => $related->slug,
                'featured_image_url' => $related->featured_image_url,
            ])->all()),

            // Pricing: stored base data (admin) and calculated selling prices (everyone).
            'regular_price' => $this->regular_price,
            'cost_price' => $this->when($isAdmin, $this->cost_price),
            'discount_type' => $this->when($isAdmin, $this->discount_type),
            'discount_value' => $this->when($isAdmin, $this->discount_value),
            'discount_starts_at' => $this->when($isAdmin, $this->discount_starts_at),
            'discount_ends_at' => $this->when($isAdmin, $this->discount_ends_at),
            'active_discount' => $activeDiscount ? [
                'type' => $activeDiscount['type'],
                'value' => $activeDiscount['value'],
                'starts_at' => $activeDiscount['starts_at'],
                'ends_at' => $activeDiscount['ends_at'],
            ] : null,
            'pricing' => $this->isVariable() ? null : $pricing->forProduct($this->resource)->toArray(),
            'price_range' => $range ? [
                'min' => $this->rangeBound($range['min']),
                'max' => $this->rangeBound($range['max']),
            ] : null,

            // Inventory: a variable product's stock is the sum of its variations.
            'manage_stock' => $this->manage_stock,
            'stock_quantity' => $this->when(! $this->isVariable(), $this->stock_quantity),
            'available_quantity' => $this->when(
                ! $this->isVariable() || $this->relationLoaded('variations') || array_key_exists('variations_sum_quantity', $this->resource->getAttributes()),
                fn (): int => $this->availableQuantity(),
            ),
            'low_stock_threshold' => $this->when($isAdmin, $this->low_stock_threshold),
            'backorders' => $this->backorders,
            'stock_status' => $this->stock_status,
            'rating_average' => $this->whenHas('rating_average'),
            'rating_count' => $this->whenHas('rating_count'),
            'variations_count' => $this->whenCounted('variations'),

            // Shipping & tax.
            'weight' => $this->weight,
            'length' => $this->length,
            'width' => $this->width,
            'height' => $this->height,
            'shipping_class_id' => $this->shipping_class_id,
            'tax_class' => $this->tax_class,

            // SEO.
            'meta_title' => $this->meta_title,
            'meta_keyword' => $this->meta_keyword,
            'meta_description' => $this->meta_description,

            'variations' => $this->whenLoaded('variations', fn (): array => ProductVariationResource::collection($this->variations)->resolve($request)),
            'author' => $this->when($isAdmin, fn () => $this->whenLoaded('author', fn () => $this->author ? [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ] : null)),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * @return array{base_price: string, final_price: string}
     */
    private function rangeBound(PriceBreakdown $price): array
    {
        return ['base_price' => $price->base(), 'final_price' => $price->final()];
    }
}
