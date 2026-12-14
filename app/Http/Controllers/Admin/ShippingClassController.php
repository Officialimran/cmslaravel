<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveShippingClassRequest;
use App\Models\ShippingClass;
use App\Services\ShipmentService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shipping classes page (create and edit happen in a dialog). Route permissions: shipping.view, shipping.update.
 */
class ShippingClassController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly ShipmentService $shipments) {}

    public function index(): Response
    {
        return Inertia::render('ShippingClasses/Index', [
            'classes' => ShippingClass::query()->withCount('products')->orderBy('name')->get(),
        ]);
    }

    public function store(SaveShippingClassRequest $request): RedirectResponse
    {
        $this->shipments->saveShippingClass($request->validated());
        $this->toast('Shipping class created.');

        return back();
    }

    public function update(SaveShippingClassRequest $request, ShippingClass $shippingClass): RedirectResponse
    {
        $this->shipments->saveShippingClass($request->validated(), $shippingClass);
        $this->toast('Shipping class updated.');

        return back();
    }

    /**
     * Products in the class keep their other settings and simply lose the class.
     */
    public function destroy(ShippingClass $shippingClass): RedirectResponse
    {
        $shippingClass->delete();
        $this->toast('Shipping class deleted.');

        return back();
    }
}
