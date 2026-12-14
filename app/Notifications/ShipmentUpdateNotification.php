<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\Shipment;

/**
 * To the customer: a parcel of their order was sent or its tracking changed.
 */
class ShipmentUpdateNotification extends StoreNotification
{
    public function __construct(Order $order, Shipment $shipment, ?string $location = null)
    {
        $shipment->loadMissing('courier');

        $message = match ($shipment->status) {
            ShipmentStatus::Pending => 'A parcel of your order is being prepared for the courier.',
            ShipmentStatus::InTransit => 'A parcel of your order is on its way.',
            ShipmentStatus::OutForDelivery => 'A parcel of your order is out for delivery today.',
            ShipmentStatus::Delivered => 'A parcel of your order has been delivered.',
            ShipmentStatus::Failed => 'The courier could not deliver a parcel of your order. They will try again or contact you.',
            ShipmentStatus::Returned => 'A parcel of your order is being returned to us. We will contact you.',
        };

        parent::__construct(
            event: NotificationEvent::ShippingUpdate,
            title: "Order {$order->order_number}: {$shipment->status->label()}",
            message: $message,
            lines: array_values(array_filter([
                $shipment->courier_name ? "Courier: {$shipment->courier_name}" : null,
                $shipment->tracking_number ? "Tracking number: {$shipment->tracking_number}" : null,
                $shipment->trackingUrl() ? "Track it: {$shipment->trackingUrl()}" : null,
                $location ? "Location: {$location}" : null,
            ])),
            customerPath: "/orders/{$order->order_number}",
            meta: ['order_id' => $order->id, 'order_number' => $order->order_number, 'shipment_id' => $shipment->id, 'status' => $shipment->status->value],
        );
    }
}
