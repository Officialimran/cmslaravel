<?php

namespace App\Http\Resources;

use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockTransfer
 */
class StockTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transfer_number' => $this->transfer_number,
            'from_warehouse' => $this->whenLoaded('fromWarehouse', fn () => ['id' => $this->fromWarehouse->id, 'name' => $this->fromWarehouse->name, 'code' => $this->fromWarehouse->code]),
            'to_warehouse' => $this->whenLoaded('toWarehouse', fn () => ['id' => $this->toWarehouse->id, 'name' => $this->toWarehouse->name, 'code' => $this->toWarehouse->code]),
            'admin' => $this->whenLoaded('admin', fn () => $this->admin ? ['id' => $this->admin->id, 'name' => $this->admin->name] : null),
            'reference' => $this->reference,
            'note' => $this->note,
            'total_quantity' => $this->total_quantity,
            'items_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (StockTransferItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_variation_id' => $item->product_variation_id,
                'product_name' => $item->product_name,
                'variation_label' => $item->variation_label,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
            ])->all()),
            'transferred_at' => $this->transferred_at,
            'created_at' => $this->created_at,
        ];
    }
}
