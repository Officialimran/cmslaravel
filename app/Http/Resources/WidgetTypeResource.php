<?php

namespace App\Http\Resources;

use App\Models\WidgetType;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A widget type with its full, normalized schema (every field definition in the same shape).
 *
 * @mixin WidgetType
 */
class WidgetTypeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $definition = app(WidgetTypeRegistry::class)->find($this->key);

        return [
            ...($definition ?? []),
            'id' => $this->id,
            'key' => $this->key,
            'position' => $this->position,
            'widgets_count' => $this->whenCounted('widgets'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
