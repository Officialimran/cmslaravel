<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBlogCategoryRequest;
use App\Http\Resources\BlogCategoryResource;
use App\Models\BlogCategory;
use App\Services\BlogCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Blog category management. Route-level permissions: blog-categories.{view,create,update,delete}.
 */
class BlogCategoryController extends Controller
{
    public function __construct(private readonly BlogCategoryService $categories) {}

    /**
     * Paginated list, or every category when ?all=1 (for select inputs).
     * Filters: search (name), status.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = BlogCategory::query()
            ->withCount('blogs')
            ->filter($request->only(['search', 'status']))
            ->orderBy('name');

        return BlogCategoryResource::collection(
            $request->boolean('all') ? $query->get() : $query->paginate($this->perPage($request))->withQueryString()
        );
    }

    public function store(SaveBlogCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($request->validated());

        return (new BlogCategoryResource($category))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(BlogCategory $blogCategory): BlogCategoryResource
    {
        return new BlogCategoryResource($blogCategory->loadCount('blogs'));
    }

    public function update(SaveBlogCategoryRequest $request, BlogCategory $blogCategory): BlogCategoryResource
    {
        return new BlogCategoryResource($this->categories->update($blogCategory, $request->validated()));
    }

    public function destroy(BlogCategory $blogCategory): Response
    {
        $this->categories->delete($blogCategory);

        return response()->noContent();
    }
}
