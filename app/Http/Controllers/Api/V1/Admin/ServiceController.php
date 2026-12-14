<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use App\Services\ServiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Service management. Route-level permissions: services.{view,create,update,delete}.
 */
class ServiceController extends Controller
{
    /**
     * Relations returned with every service.
     *
     * @var list<string>
     */
    private const RELATIONS = ['categories:id,name,slug', 'author:id,name'];

    public function __construct(private readonly ServiceService $services) {}

    /**
     * Filters: search, status (1|0), category_id, category (slug), is_featured, is_trending,
     * is_home, published_from, published_to. Sorting: ?sort=title or ?sort=-published_at
     * (see Service::SORTABLE). Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $services = Service::query()
            ->with(self::RELATIONS)
            ->filter($request->only(Service::FILTERS))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ServiceResource::collection($services);
    }

    public function store(SaveServiceRequest $request): JsonResponse
    {
        $service = $this->services->create($request->validated(), $request->user(AuthGuard::Admin->value));

        return (new ServiceResource($service->load([...self::RELATIONS, 'widgets'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Service $service): ServiceResource
    {
        return new ServiceResource($service->load([...self::RELATIONS, 'widgets']));
    }

    public function update(SaveServiceRequest $request, Service $service): ServiceResource
    {
        $service = $this->services->update($service, $request->validated());

        return new ServiceResource($service->load([...self::RELATIONS, 'widgets']));
    }

    public function destroy(Service $service): Response
    {
        $this->services->delete($service);

        return response()->noContent();
    }
}
