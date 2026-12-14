<?php

namespace App\Http\Resources;

use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Service
 */
class ServiceResource extends JsonResource
{
    /**
     * Transform the resource into an array. Every API response carries the content; only the
     * admin panel's list page leaves it out, as that table never shows it.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subheading' => $this->subheading,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'content' => $this->when(! $request->routeIs('admin.services.index'), fn () => $this->content),
            'thumbnail_url' => $this->thumbnail_url,
            'cover_url' => $this->cover_url,
            'published_at' => $this->published_at,
            'is_featured' => $this->is_featured,
            'is_trending' => $this->is_trending,
            'is_home' => $this->is_home,
            'status' => $this->status,
            // Only for the admin panel's form (selected categories); API clients use `categories`.
            'category_ids' => $this->when(! $request->is('api/*'), fn () => $this->whenLoaded('categories', fn () => $this->categories->modelKeys())),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn (ServiceCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ])->all()),
            'widgets' => $this->whenLoaded('widgets', fn (): array => WidgetResource::collection($this->widgets)->resolve($request)),
            'author' => $this->whenLoaded('author', fn () => $this->author ? [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ] : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
