<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveProductCategoryRequest;
use App\Http\Resources\ProductCategoryResource;
use App\Models\ProductCategory;
use App\Services\ProductCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Product category management. Route-level permissions: product-categories.{view,create,update,delete}.
 */
class ProductCategoryController extends Controller
{
    public function __construct(private readonly ProductCategoryService $categories) {}

    /**
     * Filters: search, status (1|0), parent_id (id or "root"). Sorting: ?sort=name | position | -products_count.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $categories = ProductCategory::query()
            ->with('parent:id,name,slug')
            ->withCount(['products', 'children'])
            ->filter($request->only(['search', 'status', 'parent_id']))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ProductCategoryResource::collection($categories);
    }

    public function store(SaveProductCategoryRequest $request): JsonResponse
    {
        return (new ProductCategoryResource($this->categories->create($request->validated())->load('parent')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(ProductCategory $productCategory): ProductCategoryResource
    {
        return new ProductCategoryResource($productCategory->load(['parent', 'children'])->loadCount('products'));
    }

    public function update(SaveProductCategoryRequest $request, ProductCategory $productCategory): ProductCategoryResource
    {
        return new ProductCategoryResource($this->categories->update($productCategory, $request->validated())->load('parent'));
    }

    public function destroy(ProductCategory $productCategory): Response
    {
        $this->categories->delete($productCategory);

        return response()->noContent();
    }
}
