<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePostRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Post management. Route-level permissions: posts.{view,create,update,delete};
 * activating a post additionally requires posts.publish (enforced in PostService).
 */
class PostController extends Controller
{
    public function __construct(private readonly PostService $posts) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $posts = Post::query()
            ->with(['categories:id,name,slug', 'author:id,name'])
            ->filter($request->only(['search', 'status', 'category_id']))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return PostResource::collection($posts);
    }

    public function store(SavePostRequest $request): JsonResponse
    {
        $post = $this->posts->create($request->validated(), $request->user(AuthGuard::Admin->value));

        return (new PostResource($post->load(['categories:id,name,slug', 'author:id,name', 'widgets'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Post $post): PostResource
    {
        return new PostResource($post->load(['categories:id,name,slug', 'author:id,name', 'widgets']));
    }

    public function update(SavePostRequest $request, Post $post): PostResource
    {
        $post = $this->posts->update($post, $request->validated(), $request->user(AuthGuard::Admin->value));

        return new PostResource($post->load(['categories:id,name,slug', 'author:id,name', 'widgets']));
    }

    public function destroy(Post $post): Response
    {
        $post->delete();

        return response()->noContent();
    }
}
