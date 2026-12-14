<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBlogRequest;
use App\Http\Resources\BlogResource;
use App\Models\Blog;
use App\Services\BlogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Blog management. Route-level permissions: blogs.{view,create,update,delete}.
 */
class BlogController extends Controller
{
    /**
     * Relations returned with every blog.
     *
     * @var list<string>
     */
    private const RELATIONS = ['categories:id,name,slug', 'author:id,name'];

    public function __construct(private readonly BlogService $blogs) {}

    /**
     * Filters: search, status, category_id, category (slug), is_featured, is_trending,
     * is_home, published_from, published_to. Sorting: ?sort=title or ?sort=-published_at
     * (see Blog::SORTABLE). Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $blogs = Blog::query()
            ->with(self::RELATIONS)
            ->filter($request->only(Blog::FILTERS))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return BlogResource::collection($blogs);
    }

    public function store(SaveBlogRequest $request): JsonResponse
    {
        $blog = $this->blogs->create($request->validated(), $request->user(AuthGuard::Admin->value));

        return (new BlogResource($blog->load([...self::RELATIONS, 'widgets'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Blog $blog): BlogResource
    {
        return new BlogResource($blog->load([...self::RELATIONS, 'widgets']));
    }

    public function update(SaveBlogRequest $request, Blog $blog): BlogResource
    {
        $blog = $this->blogs->update($blog, $request->validated());

        return new BlogResource($blog->load([...self::RELATIONS, 'widgets']));
    }

    public function destroy(Blog $blog): Response
    {
        $this->blogs->delete($blog);

        return response()->noContent();
    }
}
