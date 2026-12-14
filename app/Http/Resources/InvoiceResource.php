<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An invoice or credit note. The issuing staff member is admin-only.
 *
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->routeIs('admin.*', 'api.v1.admin.*');

        return [
            'id' => $this->id,
            'number' => $this->number,
            'type' => $this->type,
            'type_label' => $this->type->label(),
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'currency' => $this->currency,
            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'billing_address' => $this->billing_address,
            'lines' => $this->when($this->isCreditNote(), $this->lines ?? []),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'shipping_total' => $this->shipping_total,
            'tax_total' => $this->tax_total,
            'grand_total' => $this->grand_total,
            'note' => $this->note,
            'credits_invoice' => $this->whenLoaded('invoice', fn (): ?string => $this->invoice?->number),
            'return_request_id' => $this->return_request_id,
            'order' => $this->whenLoaded('order', fn (): array => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
            ]),
            'admin' => $this->when($isAdmin, fn () => $this->whenLoaded('admin', fn (): ?string => $this->admin?->name)),
            'issued_at' => $this->issued_at,
            'voided_at' => $this->voided_at,
        ];
    }
}
