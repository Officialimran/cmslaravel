<?php

namespace App\Http\Resources;

use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Warehouse
 */
class WarehouseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'contact_person' => $this->contact_person,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'city' => $this->city,
            'country' => $this->country,
            'is_default' => $this->is_default,
            'status' => $this->status,
            'items_count' => $this->when(isset($this->items_count), fn (): int => (int) $this->items_count),
            'units' => $this->when(isset($this->units), fn (): int => (int) $this->units),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
