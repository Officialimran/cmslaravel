<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FreeShippingRequirement;
use App\Enums\ShippingMethodType;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveShippingZoneRequest;
use App\Models\ShippingClass;
use App\Models\ShippingZone;
use App\Services\ShippingService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shipping zones with their locations and methods. Route permissions: shipping.view, shipping.update.
 */
class ShippingZoneController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly ShippingService $shipping) {}

    public function index(): Response
    {
        return Inertia::render('ShippingZones/Index', [
            'zones' => $this->shipping->zones(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('ShippingZones/Form', [...$this->formOptions(), 'zone' => null]);
    }

    public function store(SaveShippingZoneRequest $request): RedirectResponse
    {
        $zone = $this->shipping->saveZone($request->validated());
        $this->toast("Shipping zone {$zone->name} created.");

        return to_route('admin.shipping-zones.index');
    }

    public function edit(ShippingZone $shippingZone): Response
    {
        return Inertia::render('ShippingZones/Form', [...$this->formOptions(), 'zone' => $shippingZone->load(['locations', 'methods'])]);
    }

    public function update(SaveShippingZoneRequest $request, ShippingZone $shippingZone): RedirectResponse
    {
        $this->shipping->saveZone($request->validated(), $shippingZone);
        $this->toast("Shipping zone {$shippingZone->name} updated.");

        return to_route('admin.shipping-zones.index');
    }

    public function destroy(ShippingZone $shippingZone): RedirectResponse
    {
        $shippingZone->delete();
        $this->toast("Shipping zone {$shippingZone->name} deleted.");

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'methodTypes' => ShippingMethodType::options(),
            'requirements' => FreeShippingRequirement::options(),
            'shippingClasses' => ShippingClass::query()->orderBy('name')->get(['id', 'name']),
            'currency' => config('ecommerce.currency'),
        ];
    }
}
