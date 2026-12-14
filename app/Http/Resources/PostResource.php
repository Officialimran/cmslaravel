<?php

namespace App\Http\Resources;

use App\Models\Category;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Post
 */
class PostResource extends JsonResource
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
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'body' => $this->when(! $request->routeIs('*.posts.index'), fn () => $this->body),
            'thumbnail_url' => $this->thumbnail_url,
            'cover_image_url' => $this->cover_image_url,
            'status' => $this->status,
            'published_at' => $this->published_at,
            // Only for the admin panel's form (selected categories); API clients use `categories`.
            'category_ids' => $this->when(! $request->is('api/*'), fn () => $this->whenLoaded('categories', fn () => $this->categories->modelKeys())),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn (Category $category): array => [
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
