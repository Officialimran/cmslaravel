<?php

namespace App\Http\Resources;

use App\Models\Widget;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A widget: the four common fields, the custom fields its type defines (defaults filled in) and,
 * when the type has them, its entries. Each image comes with its public URL ("photo_url"); its Media
 * Library path ("photo") is only included for the admin panel's form.
 *
 * @mixin Widget
 */
class WidgetResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $withPaths = ! $request->is('api/*');

        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => app(WidgetTypeRegistry::class)->find($this->type)['label'] ?? $this->type,
            'position' => $this->position,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'content' => $this->content,
            // The Media Library path, only for the admin panel's form; API clients use `image_url`.
            'image' => $this->when($withPaths, fn () => $this->image_path),
            'image_url' => $this->image_url,
            'fields' => (object) $this->presentedFields($withPaths),
            'items' => $this->when($this->hasItems(), fn (): array => $this->presentedItems($withPaths)),
        ];
    }
}
