<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCourierRequest;
use App\Models\Courier;
use App\Services\ShipmentService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Couriers page (create and edit happen in a dialog). Route permissions: shipping.view, shipping.update.
 */
class CourierController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly ShipmentService $shipments) {}

    public function index(): Response
    {
        return Inertia::render('Couriers/Index', [
            'couriers' => Courier::query()->withCount('shipments')->orderBy('name')->get(),
        ]);
    }

    public function store(SaveCourierRequest $request): RedirectResponse
    {
        $this->shipments->saveCourier($request->validated());
        $this->toast('Courier added.');

        return back();
    }

    public function update(SaveCourierRequest $request, Courier $courier): RedirectResponse
    {
        $this->shipments->saveCourier($request->validated(), $courier);
        $this->toast('Courier updated.');

        return back();
    }

    /**
     * Shipments keep the courier's name after it is deleted.
     */
    public function destroy(Courier $courier): RedirectResponse
    {
        $courier->delete();
        $this->toast('Courier deleted.');

        return back();
    }
}
