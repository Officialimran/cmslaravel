<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use App\Models\Payment;

/**
 * To the customer: money was refunded to them.
 */
class RefundIssuedNotification extends StoreNotification
{
    public function __construct(Order $order, Payment $refund)
    {
        parent::__construct(
            event: NotificationEvent::RefundUpdate,
            title: "Refund for order {$order->order_number}",
            message: 'We have refunded '.self::money($order->currency, $refund->amount)." to you ({$refund->method_name}).",
            lines: array_filter([
                $refund->note ? "Note: {$refund->note}" : null,
                'Depending on your bank or wallet it can take a few days to show.',
            ]),
            customerPath: "/orders/{$order->order_number}",
            meta: ['order_id' => $order->id, 'order_number' => $order->order_number, 'payment_id' => $refund->id],
        );
    }
}
