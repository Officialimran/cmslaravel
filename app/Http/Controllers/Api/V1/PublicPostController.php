<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only access to active, published content for the website frontend.
 */
class PublicPostController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $posts = Post::query()
            ->published()
            ->with(['categories:id,name,slug', 'author:id,name'])
            ->when($request->filled('category'), fn ($q) => $q->whereRelation('categories', 'slug', $request->string('category')->toString()))
            ->latest('published_at')
            ->paginate($this->perPage($request, 10, 50))
            ->withQueryString();

        return PostResource::collection($posts);
    }

    public function show(string $slug): PostResource
    {
        $post = Post::query()
            ->published()
            ->with(['categories:id,name,slug', 'author:id,name', 'widgets'])
            ->where('slug', $slug)
            ->firstOrFail();

        return new PostResource($post);
    }
}
