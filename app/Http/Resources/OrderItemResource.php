<?php

namespace App\Http\Resources;

use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order line with the prices recorded at checkout. Cost price is for admins only.
 *
 * @mixin OrderItem
 */
class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->routeIs('admin.*', 'api.v1.admin.*');

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product_variation_id' => $this->product_variation_id,
            'product_name' => $this->product_name,
            'sku' => $this->sku,
            'variation_label' => $this->variation_label,
            'color_name' => $this->color_name,
            'color_code' => $this->color_code,
            'size' => $this->size,
            'image_url' => $this->image_url,
            'quantity' => $this->quantity,
            'backordered_quantity' => $this->backordered_quantity,
            'regular_price' => $this->regular_price,
            'discount_type' => $this->discount_type,
            'discount_value' => $this->discount_value,
            'discount_amount' => $this->discount_amount,
            'unit_price' => $this->unit_price,
            'line_subtotal' => $this->line_subtotal,
            'line_discount' => $this->line_discount,
            'line_total' => $this->line_total,
            'coupon_discount' => $this->coupon_discount,
            'tax_label' => $this->tax_label,
            'tax_rate' => $this->tax_rate,
            'tax_amount' => $this->tax_amount,
            'cost_price' => $this->when($isAdmin, $this->cost_price),
            'tax_class' => $this->when($isAdmin, $this->tax_class),
        ];
    }
}
