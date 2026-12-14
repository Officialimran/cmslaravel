<?php

namespace App\Http\Resources;

use App\Models\Menu;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Menu
 */
class MenuResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'locations' => $this->whenLoaded('locations', fn () => $this->locations->pluck('location')->values()),
            'items_count' => $this->whenCounted('items'),
            // Resolved to a plain list so it is never wrapped in "data", whichever way the menu is serialized.
            'items' => $this->whenLoaded('items', fn () => MenuItemResource::collection($this->items)->resolve($request)),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
