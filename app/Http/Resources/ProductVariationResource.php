<?php

namespace App\Http\Resources;

use App\Models\ProductVariation;
use App\Services\Pricing\PricingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A variation exposes only its color, size, SKU, quantity and price, plus its id (to add it
 * to a cart) and the selling price after the product's inherited discount.
 *
 * @mixin ProductVariation
 */
class ProductVariationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'color_name' => $this->color_name,
            'color_code' => $this->color_code,
            'size' => $this->size,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'price' => $this->price,
            'final_price' => $this->when(
                $this->relationLoaded('product'),
                fn (): string => app(PricingService::class)->forVariation($this->resource, $this->product)->final(),
            ),
        ];
    }
}
