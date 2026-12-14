<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveWarehouseRequest;
use App\Http\Resources\WarehouseResource;
use App\Models\Warehouse;
use App\Services\WarehouseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Warehouse management. Route-level permissions: warehouses.{view,create,update,delete}.
 */
class WarehouseController extends Controller
{
    public function __construct(private readonly WarehouseService $warehouses) {}

    /**
     * Filters: search, status (1|0). Each warehouse carries its stock units and item count.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $warehouses = Warehouse::query()
            ->withSum('inventory as units', 'quantity')
            ->withCount(['inventory as items_count' => fn (Builder $query) => $query->where('quantity', '>', 0)])
            ->filter($request->only(['search', 'status']))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return WarehouseResource::collection($warehouses);
    }

    public function store(SaveWarehouseRequest $request): JsonResponse
    {
        return (new WarehouseResource($this->warehouses->create($request->validated())))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Warehouse $warehouse): WarehouseResource
    {
        return new WarehouseResource($warehouse->loadSum('inventory as units', 'quantity'));
    }

    public function update(SaveWarehouseRequest $request, Warehouse $warehouse): WarehouseResource
    {
        return new WarehouseResource($this->warehouses->update($warehouse, $request->validated()));
    }

    public function destroy(Warehouse $warehouse): Response
    {
        $this->warehouses->delete($warehouse);

        return response()->noContent();
    }
}
