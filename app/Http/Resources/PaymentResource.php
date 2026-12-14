<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payment or refund transaction. Gateway responses, staff names and notes are admin-only.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->routeIs('admin.*', 'api.v1.admin.*');

        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->type->label(),
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'method_name' => $this->method_name,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'transaction_id' => $this->transaction_id,
            'order' => $this->when($isAdmin, fn () => $this->whenLoaded('order', fn (): array => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'customer_name' => $this->order->customer_name,
                'grand_total' => $this->order->grand_total,
            ])),
            'gateway' => $this->when($isAdmin, $this->gateway),
            'gateway_response' => $this->when($isAdmin, $this->gateway_response),
            'note' => $this->when($isAdmin, $this->note),
            'admin' => $this->when($isAdmin, fn () => $this->whenLoaded('admin', fn (): ?string => $this->admin?->name)),
            'processed_at' => $this->processed_at,
            'created_at' => $this->created_at,
        ];
    }
}
