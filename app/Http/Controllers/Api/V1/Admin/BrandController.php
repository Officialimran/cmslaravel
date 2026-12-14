<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBrandRequest;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Services\BrandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Brand management. Route-level permissions: brands.{view,create,update,delete}.
 */
class BrandController extends Controller
{
    public function __construct(private readonly BrandService $brands) {}

    /**
     * Filters: search, status (1|0). Sorting: ?sort=name | -created_at | -products_count. Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $brands = Brand::query()
            ->withCount('products')
            ->filter($request->only(['search', 'status']))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return BrandResource::collection($brands);
    }

    public function store(SaveBrandRequest $request): JsonResponse
    {
        return (new BrandResource($this->brands->create($request->validated())))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Brand $brand): BrandResource
    {
        return new BrandResource($brand->loadCount('products'));
    }

    public function update(SaveBrandRequest $request, Brand $brand): BrandResource
    {
        return new BrandResource($this->brands->update($brand, $request->validated()));
    }

    public function destroy(Brand $brand): Response
    {
        $this->brands->delete($brand);

        return response()->noContent();
    }
}
