<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveServiceCategoryRequest;
use App\Http\Resources\ServiceCategoryResource;
use App\Models\ServiceCategory;
use App\Services\ServiceCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ServiceCategoryController extends Controller
{
    public function __construct(private readonly ServiceCategoryService $categories) {}

    /**
     * Paginated list, or every category when ?all=1 (for select inputs).
     * Filters: search (name), status.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = ServiceCategory::query()
            ->withCount('services')
            ->filter($request->only(['search', 'status']))
            ->orderBy('name');

        return ServiceCategoryResource::collection(
            $request->boolean('all') ? $query->get() : $query->paginate($this->perPage($request))->withQueryString()
        );
    }

    public function store(SaveServiceCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($request->validated());

        return (new ServiceCategoryResource($category))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(ServiceCategory $serviceCategory): ServiceCategoryResource
    {
        return new ServiceCategoryResource($serviceCategory->loadCount('services'));
    }

    public function update(SaveServiceCategoryRequest $request, ServiceCategory $serviceCategory): ServiceCategoryResource
    {
        return new ServiceCategoryResource($this->categories->update($serviceCategory, $request->validated()));
    }

    public function destroy(ServiceCategory $serviceCategory): Response
    {
        $this->categories->delete($serviceCategory);

        return response()->noContent();
    }
}
