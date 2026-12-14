<?php

namespace App\Http\Resources;

use App\Enums\MenuItemType;
use App\Enums\PostStatus;
use App\Models\MenuItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A menu item as edited in the admin panel. Items are returned flat; the tree
 * is described by `parent_id` and `position` (order among siblings).
 *
 * @mixin MenuItem
 */
class MenuItemResource extends JsonResource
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
            'parent_id' => $this->parent_id,
            'position' => $this->position,
            'type' => $this->type,
            'reference_id' => $this->reference_id,
            'reference' => $this->when($this->type->referencesContent(), fn (): array => $this->reference()),
            'label' => $this->label,
            'url' => $this->url,
            'target' => $this->target,
            'rel' => $this->rel,
            'icon' => $this->icon,
            'image_path' => $this->image_path,
            'image_url' => $this->image_url,
            'description' => $this->description,
            'badge' => $this->badge,
            'css_class' => $this->css_class,
            'style' => $this->style,
            'visibility' => $this->visibility,
            'is_mega' => $this->is_mega,
            'mega_columns' => $this->mega_columns,
            'is_active' => $this->is_active,
        ];
    }

    /**
     * The linked content's current title and whether visitors can see it
     * (the item is hidden on the website while they cannot).
     *
     * @return array{title: string|null, exists: bool, is_public: bool}
     */
    private function reference(): array
    {
        if ($this->type === MenuItemType::Post) {
            $post = $this->relationLoaded('post') ? $this->post : null;

            return [
                'title' => $post?->title,
                'exists' => $post !== null,
                'is_public' => $post !== null && $post->status === PostStatus::Active && $post->published_at?->isPast() === true,
            ];
        }

        $category = $this->relationLoaded('category') ? $this->category : null;

        return [
            'title' => $category?->name,
            'exists' => $category !== null,
            'is_public' => $category !== null && $category->is_active,
        ];
    }
}
