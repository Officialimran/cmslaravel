<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\ReturnRequest;

/**
 * To staff: a customer asked to return items.
 */
class ReturnRequestedNotification extends StoreNotification
{
    public function __construct(ReturnRequest $return)
    {
        $return->loadMissing('order:id,order_number,customer_name');

        parent::__construct(
            event: NotificationEvent::ReturnRequested,
            title: "Return request {$return->return_number}",
            message: "{$return->order->customer_name} asked to return items of order {$return->order->order_number} ({$return->reason->label()}).",
            lines: array_filter(['Items worth '.self::money($return->currency, $return->items_total), $return->customer_note ? "Customer note: {$return->customer_note}" : null]),
            adminUrl: route('admin.returns.show', $return),
            meta: ['return_request_id' => $return->id, 'order_id' => $return->order_id],
        );
    }
}
