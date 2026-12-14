<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use App\Models\Payment;

/**
 * To the customer: a payment for their order was received or confirmed.
 */
class PaymentReceivedNotification extends StoreNotification
{
    public function __construct(Order $order, Payment $payment)
    {
        $due = $order->balanceDue();

        parent::__construct(
            event: NotificationEvent::PaymentConfirmed,
            title: "Payment received for order {$order->order_number}",
            message: 'We have received your payment of '.self::money($order->currency, $payment->amount)." ({$payment->method_name}).",
            lines: array_filter([
                $payment->transaction_id ? "Reference: {$payment->transaction_id}" : null,
                bccomp($due, '0', 2) > 0 ? 'Still to pay: '.self::money($order->currency, $due) : 'Your order is fully paid.',
            ]),
            customerPath: "/orders/{$order->order_number}",
            meta: ['order_id' => $order->id, 'order_number' => $order->order_number, 'payment_id' => $payment->id],
        );
    }
}
