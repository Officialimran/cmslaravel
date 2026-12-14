<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Models\ReturnRequest;

/**
 * To the customer: their return request was received, approved, rejected, received or completed.
 */
class ReturnStatusNotification extends StoreNotification
{
    public function __construct(ReturnRequest $return, ?string $note = null)
    {
        $return->loadMissing('order:id,order_number');

        $message = match ($return->status) {
            ReturnStatus::Requested => "We have received your return request for order {$return->order->order_number} and will review it shortly.",
            ReturnStatus::Approved => 'Your return request has been approved.'.($return->type === ReturnType::Return ? ' Please send the items back to us.' : ''),
            ReturnStatus::Rejected => 'Unfortunately we could not accept your return request.',
            ReturnStatus::Received => 'We have received your returned items.',
            ReturnStatus::Completed => bccomp((string) $return->refund_amount, '0', 2) > 0
                ? 'Your return is complete and '.self::money($return->currency, $return->refund_amount).' has been refunded.'
                : 'Your return is complete.',
            ReturnStatus::Cancelled => 'Your return request has been cancelled.',
        };

        parent::__construct(
            event: NotificationEvent::RefundUpdate,
            title: "Return {$return->return_number}: {$return->status->label()}",
            message: $message,
            lines: $note !== null && $note !== '' ? [$note] : [],
            customerPath: "/returns/{$return->return_number}",
            meta: ['return_request_id' => $return->id, 'return_number' => $return->return_number, 'status' => $return->status->value],
        );
    }
}
