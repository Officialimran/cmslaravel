<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Enums\OrderStatus;
use App\Models\Order;

/**
 * To the customer: their order moved to a new status.
 */
class OrderStatusNotification extends StoreNotification
{
    public function __construct(Order $order, OrderStatus $status)
    {
        $message = match ($status) {
            OrderStatus::Confirmed => 'Your order has been confirmed.',
            OrderStatus::Processing => 'We are preparing your order.',
            OrderStatus::OnHold => 'Your order is on hold. We will contact you if we need anything.',
            OrderStatus::Shipped => 'Your order is on its way.',
            OrderStatus::Delivered => 'Your order has been delivered. We hope you enjoy it!',
            OrderStatus::Cancelled => 'Your order has been cancelled.',
            OrderStatus::Refunded => 'Your order has been refunded.',
            OrderStatus::Failed => 'We could not complete your order.',
            OrderStatus::Pending => 'Your order is waiting to be processed.',
        };

        parent::__construct(
            event: NotificationEvent::OrderStatus,
            title: "Order {$order->order_number}: {$status->label()}",
            message: $message,
            customerPath: "/orders/{$order->order_number}",
            meta: ['order_id' => $order->id, 'order_number' => $order->order_number, 'status' => $status->value],
        );
    }
}
