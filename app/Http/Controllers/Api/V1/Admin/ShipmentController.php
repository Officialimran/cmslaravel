<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveShipmentRequest;
use App\Http\Requests\Admin\TrackShipmentRequest;
use App\Http\Resources\ShipmentResource;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\ShipmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Shipments and tracking updates. Route permissions: shipments.{view,create,update,delete}.
 */
class ShipmentController extends Controller
{
    public function __construct(private readonly ShipmentService $shipments) {}

    /**
     * Filters: search, status, courier_id, from, to. Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return ShipmentResource::collection(
            Shipment::query()
                ->with(['order:id,order_number,customer_name,status', 'courier'])
                ->filter($request->only(Shipment::FILTERS))
                ->latest('id')
                ->paginate($this->perPage($request))
                ->withQueryString()
        );
    }

    public function show(Shipment $shipment): ShipmentResource
    {
        return new ShipmentResource($shipment->load(['order:id,order_number,customer_name,status', 'courier', 'events']));
    }

    public function store(SaveShipmentRequest $request, Order $order): JsonResponse
    {
        $shipment = $this->shipments->create($order, $request->validated(), $this->admin($request));

        return $this->show($shipment)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(SaveShipmentRequest $request, Shipment $shipment): ShipmentResource
    {
        return $this->show($this->shipments->update($shipment, $request->safe()->except('status')));
    }

    public function track(TrackShipmentRequest $request, Shipment $shipment): ShipmentResource
    {
        return $this->show($this->shipments->track($shipment, $request->validated(), $this->admin($request)));
    }

    public function destroy(Shipment $shipment): Response
    {
        $this->shipments->delete($shipment);

        return response()->noContent();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(AuthGuard::Admin->value);
    }
}
