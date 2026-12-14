<?php

namespace App\Http\Resources;

use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockMovement
 */
class StockMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->type->label(),
            'quantity' => $this->quantity,
            'balance_after' => $this->balance_after,
            'product_id' => $this->product_id,
            'product_variation_id' => $this->product_variation_id,
            'product_name' => $this->product_name,
            'variation_label' => $this->variation_label,
            'sku' => $this->sku,
            'reason' => $this->reason,
            'reference' => $this->reference,
            'note' => $this->note,
            'warehouse' => $this->whenLoaded('warehouse', fn () => [
                'id' => $this->warehouse->id,
                'name' => $this->warehouse->name,
                'code' => $this->warehouse->code,
            ]),
            'admin' => $this->whenLoaded('admin', fn () => $this->admin ? ['id' => $this->admin->id, 'name' => $this->admin->name] : null),
            'stock_transfer_id' => $this->stock_transfer_id,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'created_at' => $this->created_at,
        ];
    }
}
