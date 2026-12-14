<?php

namespace App\Http\Resources;

use App\Models\ReturnRequest;
use App\Models\ReturnRequestEvent;
use App\Models\ReturnRequestItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A return request with its items and history. Staff notes and names are admin-only.
 *
 * @mixin ReturnRequest
 */
class ReturnRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->routeIs('admin.*', 'api.v1.admin.*');

        return [
            'id' => $this->id,
            'return_number' => $this->return_number,
            'type' => $this->type,
            'type_label' => $this->type->label(),
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'reason' => $this->reason,
            'reason_label' => $this->reason->label(),
            'customer_note' => $this->customer_note,
            'admin_note' => $this->when($isAdmin, $this->admin_note),
            'currency' => $this->currency,
            'items_total' => $this->items_total,
            'refund_amount' => $this->refund_amount,
            'restocked_quantity' => $this->when($isAdmin, $this->restocked_quantity),
            'order' => $this->whenLoaded('order', fn (): array => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'customer_name' => $this->order->customer_name,
                'customer_email' => $this->order->customer_email,
                'status' => $this->order->status,
                'status_label' => $this->order->status->label(),
                'grand_total' => $this->order->grand_total,
                'amount_paid' => $this->order->amount_paid,
                'refundable_amount' => $this->order->refundableAmount(),
            ]),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (ReturnRequestItem $item): array => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                'product_name' => $item->orderItem->product_name,
                'variation_label' => $item->orderItem->variation_label,
                'sku' => $item->orderItem->sku,
                'image_url' => $item->orderItem->image_url,
                'ordered_quantity' => $item->orderItem->quantity,
                'quantity' => $item->quantity,
                'restocked_quantity' => $item->restocked_quantity,
                'refund_total' => $item->refund_total,
            ])),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn (ReturnRequestEvent $event): array => [
                'id' => $event->id,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'to_status_label' => $event->to_status->label(),
                'note' => $event->note,
                'by' => $isAdmin
                    ? ($event->admin?->name ?? ($event->user_id !== null ? 'Customer' : null))
                    : ($event->admin_id !== null ? 'Store' : null),
                'created_at' => $event->created_at,
            ])),
            'payment' => $this->when($isAdmin, fn () => $this->whenLoaded('payment', fn () => $this->payment ? (new PaymentResource($this->payment))->resolve($request) : null)),
            'credit_note' => $this->whenLoaded('creditNote', fn () => $this->creditNote ? ['id' => $this->creditNote->id, 'number' => $this->creditNote->number] : null),
            'admin' => $this->when($isAdmin, fn () => $this->whenLoaded('admin', fn (): ?string => $this->admin?->name)),
            'approved_at' => $this->approved_at,
            'received_at' => $this->received_at,
            'completed_at' => $this->completed_at,
            'closed_at' => $this->closed_at,
            'created_at' => $this->created_at,
        ];
    }
}
