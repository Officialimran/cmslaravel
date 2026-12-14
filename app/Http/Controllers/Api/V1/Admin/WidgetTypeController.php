<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveWidgetTypeRequest;
use App\Http\Resources\WidgetTypeResource;
use App\Models\WidgetType;
use App\Services\WidgetTypeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Widget type management. Route-level permissions: widget-types.{view,create,update,delete}.
 */
class WidgetTypeController extends Controller
{
    public function __construct(private readonly WidgetTypeService $types) {}

    /**
     * Every type (active and inactive) in display order, with its schema.
     */
    public function index(): AnonymousResourceCollection
    {
        return WidgetTypeResource::collection(
            WidgetType::query()->withCount('widgets')->orderBy('position')->orderBy('label')->get(),
        );
    }

    public function store(SaveWidgetTypeRequest $request): JsonResponse
    {
        return (new WidgetTypeResource($this->types->create($request->validated())))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(WidgetType $widgetType): WidgetTypeResource
    {
        return new WidgetTypeResource($widgetType->loadCount('widgets'));
    }

    public function update(SaveWidgetTypeRequest $request, WidgetType $widgetType): WidgetTypeResource
    {
        return new WidgetTypeResource($this->types->update($widgetType, $request->validated()));
    }

    public function destroy(WidgetType $widgetType): Response
    {
        $this->types->delete($widgetType);

        return response()->noContent();
    }
}
