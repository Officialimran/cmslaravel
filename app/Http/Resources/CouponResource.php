<?php

namespace App\Http\Resources;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Coupon
 */
class CouponResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'description' => $this->description,
            'type' => $this->type,
            'type_label' => $this->type->label(),
            'amount' => $this->amount,
            'max_discount' => $this->max_discount,
            'min_order_amount' => $this->min_order_amount,
            'exclude_sale_items' => $this->exclude_sale_items,
            'usage_limit' => $this->usage_limit,
            'usage_limit_per_customer' => $this->usage_limit_per_customer,
            'used_count' => $this->used_count,
            'starts_at' => $this->starts_at,
            'expires_at' => $this->expires_at,
            'is_active' => $this->is_active,
            'state' => $this->state(),
            'discount_total' => $this->whenHas('usages_sum_discount', fn (): string => number_format((float) $this->usages_sum_discount, 2, '.', '')),
            'products' => $this->whenLoaded('products', fn () => $this->products->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $product->sku,
                'featured_image_url' => $product->featured_image_url,
            ])->all()),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn (ProductCategory $category): array => ['id' => $category->id, 'name' => $category->name])->all()),
            'created_at' => $this->created_at,
        ];
    }
}
