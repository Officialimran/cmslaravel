<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Category management. Route-level permissions: categories.{view,create,update,delete}.
 */
class CategoryController extends Controller
{
    /**
     * Paginated list, or every category when ?all=1 (for select inputs).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Category::query()
            ->with('parent')
            ->withCount('posts')
            ->filter($request->only(['search']))
            ->orderBy('name');

        return CategoryResource::collection(
            $request->boolean('all') ? $query->get() : $query->paginate($this->perPage($request))->withQueryString()
        );
    }

    public function store(SaveCategoryRequest $request): JsonResponse
    {
        $category = Category::create($request->validated());

        return (new CategoryResource($category->load('parent')))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Category $category): CategoryResource
    {
        return new CategoryResource($category->load('parent')->loadCount('posts'));
    }

    public function update(SaveCategoryRequest $request, Category $category): CategoryResource
    {
        $category->update($request->validated());

        return new CategoryResource($category->load('parent'));
    }

    public function destroy(Category $category): Response
    {
        $category->delete();

        return response()->noContent();
    }
}
