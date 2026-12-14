<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Models\Admin;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShippingClass;
use App\Notifications\ShipmentUpdateNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Shipments of orders, their tracking updates, and couriers.
 *
 * Tracking updates move the order along: once a parcel is on its way the order becomes Shipped,
 * and when every parcel of the order is delivered the order becomes Delivered (each only when the
 * order's current status allows it).
 */
class ShipmentService
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly StoreNotifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when the order can no longer be shipped.
     */
    public function create(Order $order, array $data, ?Admin $admin): Shipment
    {
        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Failed, OrderStatus::Refunded], true)) {
            throw ValidationException::withMessages(['courier_id' => "A {$order->status->label()} order cannot be shipped."]);
        }

        $shipment = DB::transaction(function () use ($order, $data, $admin): Shipment {
            $courier = ! empty($data['courier_id']) ? Courier::query()->findOrFail($data['courier_id']) : null;

            $shipment = $order->shipments()->create([
                'courier_id' => $courier?->id,
                'courier_name' => $courier->name ?? ($data['courier_name'] ?? null),
                'tracking_number' => $data['tracking_number'] ?? null,
                'status' => ShipmentStatus::Pending,
                'cost' => $data['cost'] ?? null,
                'note' => $data['note'] ?? null,
                'admin_id' => $admin?->id,
            ]);

            $shipment->events()->create(['status' => ShipmentStatus::Pending, 'note' => 'Shipment created.', 'admin_id' => $admin?->id, 'created_at' => now()]);

            return $shipment;
        });

        $status = ShipmentStatus::tryFrom((string) ($data['status'] ?? ''));

        if ($status !== null && $status !== ShipmentStatus::Pending) {
            $this->track($shipment, ['status' => $status->value], $admin);
        } elseif ($shipment->tracking_number !== null) {
            $this->notifier->customer($order, new ShipmentUpdateNotification($order, $shipment));
        }

        return $shipment->refresh();
    }

    /**
     * Change courier, tracking number, cost or note.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Shipment $shipment, array $data): Shipment
    {
        $courier = ! empty($data['courier_id']) ? Courier::query()->findOrFail($data['courier_id']) : null;

        $shipment->update([
            'courier_id' => $courier?->id,
            'courier_name' => $courier->name ?? ($data['courier_name'] ?? null),
            'tracking_number' => $data['tracking_number'] ?? null,
            'cost' => $data['cost'] ?? null,
            'note' => $data['note'] ?? null,
        ]);

        return $shipment;
    }

    /**
     * Add a tracking update and move the order along when it can.
     *
     * @param  array{status: string, location?: string|null, note?: string|null}  $data
     */
    public function track(Shipment $shipment, array $data, ?Admin $admin): Shipment
    {
        $status = ShipmentStatus::from($data['status']);

        DB::transaction(function () use ($shipment, $status, $data, $admin): void {
            /** @var Shipment $locked */
            $locked = Shipment::query()->whereKey($shipment->id)->lockForUpdate()->firstOrFail();

            $locked->status = $status;

            if (in_array($status, [ShipmentStatus::InTransit, ShipmentStatus::OutForDelivery, ShipmentStatus::Delivered], true)) {
                $locked->shipped_at ??= now();
            }

            $locked->delivered_at = $status === ShipmentStatus::Delivered ? ($locked->delivered_at ?? now()) : null;
            $locked->save();

            $locked->events()->create([
                'status' => $status,
                'location' => $data['location'] ?? null,
                'note' => $data['note'] ?? null,
                'admin_id' => $admin?->id,
                'created_at' => now(),
            ]);

            $shipment->setRawAttributes($locked->getAttributes(), true);
        });

        $this->advanceOrder($shipment, $admin);

        $order = Order::query()->find($shipment->order_id);

        if ($order !== null) {
            $this->notifier->customer($order, new ShipmentUpdateNotification($order, $shipment, $data['location'] ?? null));
        }

        return $shipment;
    }

    /**
     * Remove a shipment that has not left yet.
     *
     * @throws ValidationException when the parcel is already on its way.
     */
    public function delete(Shipment $shipment): void
    {
        if ($shipment->status !== ShipmentStatus::Pending) {
            throw ValidationException::withMessages(['shipment' => 'Only shipments that have not left yet can be deleted.']);
        }

        $shipment->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveCourier(array $data, ?Courier $courier = null): Courier
    {
        $data['code'] = Str::slug((string) ($data['code'] ?? $data['name']), '_');

        $courier ??= new Courier;
        $courier->fill($data)->save();

        return $courier;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveShippingClass(array $data, ?ShippingClass $class = null): ShippingClass
    {
        $data['slug'] = Str::slug((string) ($data['slug'] ?? '') ?: $data['name']);

        $class ??= new ShippingClass;
        $class->fill($data)->save();

        return $class;
    }

    private function advanceOrder(Shipment $shipment, ?Admin $admin): void
    {
        $order = $shipment->order()->firstOrFail();
        $target = match ($shipment->status) {
            ShipmentStatus::InTransit, ShipmentStatus::OutForDelivery => OrderStatus::Shipped,
            ShipmentStatus::Delivered => $order->shipments()->where('status', '!=', ShipmentStatus::Delivered)->exists() ? OrderStatus::Shipped : OrderStatus::Delivered,
            default => null,
        };

        if ($target === null || $order->status === $target) {
            return;
        }

        // A delivered parcel of an order still being prepared passes through Shipped first.
        foreach ($target === OrderStatus::Delivered && $order->status !== OrderStatus::Shipped ? [OrderStatus::Shipped, OrderStatus::Delivered] : [$target] as $status) {
            if (! $order->status->canTransitionTo($status)) {
                return;
            }

            $this->orders->changeStatus($order, $status, $admin, "Updated from shipment tracking ({$shipment->status->label()}).");
        }
    }
}
