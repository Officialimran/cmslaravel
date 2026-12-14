<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use App\Services\PaymentService;

/**
 * To staff: a customer placed an order.
 */
class NewOrderNotification extends StoreNotification
{
    public function __construct(Order $order)
    {
        parent::__construct(
            event: NotificationEvent::NewOrder,
            title: "New order {$order->order_number}",
            message: "{$order->customer_name} placed an order of ".self::money($order->currency, $order->grand_total)." ({$order->items_count} ".str('item')->plural($order->items_count).').',
            lines: array_filter(['Payment: '.(PaymentService::labels()[$order->payment_method] ?? $order->payment_method), $order->customer_note ? "Customer note: {$order->customer_note}" : null]),
            adminUrl: route('admin.orders.show', $order),
            meta: ['order_id' => $order->id, 'order_number' => $order->order_number],
        );
    }
}
