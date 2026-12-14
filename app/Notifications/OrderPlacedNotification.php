<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;

/**
 * To the customer: confirmation of the order they placed.
 */
class OrderPlacedNotification extends StoreNotification
{
    public function __construct(Order $order)
    {
        $order->loadMissing('items');
        $lines = $order->items->map(fn ($item): string => "{$item->quantity} × {$item->product_name}".($item->variation_label ? " ({$item->variation_label})" : '').' — '.self::money($order->currency, $item->line_total))->all();

        parent::__construct(
            event: NotificationEvent::OrderPlaced,
            title: "Thank you for your order {$order->order_number}",
            message: "Hi {$order->customer_name}, we have received your order and will let you know when it ships.",
            lines: [...$lines, 'Total: '.self::money($order->currency, $order->grand_total)],
            customerPath: "/orders/{$order->order_number}",
            meta: ['order_id' => $order->id, 'order_number' => $order->order_number],
        );
    }
}
