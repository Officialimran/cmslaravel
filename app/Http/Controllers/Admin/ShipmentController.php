<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ShipmentStatus;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveShipmentRequest;
use App\Http\Requests\Admin\TrackShipmentRequest;
use App\Http\Resources\ShipmentResource;
use App\Models\Admin;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\ShipmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shipments list and shipment actions on orders.
 * Route permissions: shipments.{view,create,update,delete}.
 */
class ShipmentController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly ShipmentService $shipments) {}

    /**
     * Filters: see Shipment::FILTERS.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(Shipment::FILTERS);

        return Inertia::render('Shipments/Index', [
            'shipments' => ShipmentResource::collection(
                Shipment::query()
                    ->with(['order:id,order_number,customer_name,status', 'courier'])
                    ->filter($filters)
                    ->latest('id')
                    ->paginate($this->perPage($request, 20))
                    ->withQueryString()
            ),
            'filters' => $filters,
            'statusCounts' => fn (): array => Shipment::query()->filter(array_diff_key($filters, ['status' => true]))->toBase()
                ->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->map(fn ($count): int => (int) $count)->all(),
            'statuses' => ShipmentStatus::options(),
            'couriers' => Courier::query()->orderBy('name')->get(['id', 'name'])->map(fn (Courier $courier): array => ['value' => (string) $courier->id, 'label' => $courier->name]),
        ]);
    }

    public function store(SaveShipmentRequest $request, Order $order): RedirectResponse
    {
        $this->shipments->create($order, $request->validated(), $this->admin($request));
        $this->toast('Shipment created.');

        return back();
    }

    public function update(SaveShipmentRequest $request, Shipment $shipment): RedirectResponse
    {
        $this->shipments->update($shipment, $request->safe()->except('status'));
        $this->toast('Shipment updated.');

        return back();
    }

    public function track(TrackShipmentRequest $request, Shipment $shipment): RedirectResponse
    {
        $this->shipments->track($shipment, $request->validated(), $this->admin($request));
        $this->toast("Shipment marked as {$shipment->status->label()}.");

        return back();
    }

    public function destroy(Shipment $shipment): RedirectResponse
    {
        $this->shipments->delete($shipment);
        $this->toast('Shipment deleted.');

        return back();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(Admin::WEB_GUARD);
    }
}
