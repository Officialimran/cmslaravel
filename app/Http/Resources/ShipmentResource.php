<?php

namespace App\Http\Resources;

use App\Models\Shipment;
use App\Models\ShipmentEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A shipment with its tracking history. Cost, notes and staff names are admin-only.
 *
 * @mixin Shipment
 */
class ShipmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->routeIs('admin.*', 'api.v1.admin.*');

        return [
            'id' => $this->id,
            'courier_id' => $this->courier_id,
            'courier_name' => $this->courier_name,
            'tracking_number' => $this->tracking_number,
            'tracking_url' => $this->relationLoaded('courier') ? $this->trackingUrl() : null,
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'order' => $this->when($isAdmin, fn () => $this->whenLoaded('order', fn (): array => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'customer_name' => $this->order->customer_name,
                'status' => $this->order->status,
                'status_label' => $this->order->status->label(),
            ])),
            'cost' => $this->when($isAdmin, $this->cost),
            'note' => $this->when($isAdmin, $this->note),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn (ShipmentEvent $event): array => [
                'id' => $event->id,
                'status' => $event->status,
                'status_label' => $event->status->label(),
                'location' => $event->location,
                'note' => $isAdmin ? $event->note : null,
                'created_at' => $event->created_at,
            ])->all()),
            'shipped_at' => $this->shipped_at,
            'delivered_at' => $this->delivered_at,
            'created_at' => $this->created_at,
        ];
    }
}
