<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\OrderNote;
use App\Models\OrderStatusHistory;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Orders for the admin panel, the admin API and customers. Costs, profit, internal notes and
 * request details are only exposed to admins.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->routeIs('admin.*', 'api.v1.admin.*');

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'payment_method' => $this->payment_method,
            'payment_method_label' => PaymentService::labels()[$this->payment_method] ?? $this->payment_method,
            'payment_status' => $this->payment_status,
            'payment_status_label' => $this->payment_status->label(),
            'currency' => $this->currency,
            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'customer_phone' => $this->customer_phone,
            'is_guest' => $this->isGuest(),
            'customer' => $this->when($isAdmin, fn () => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'email' => $this->customer->email,
            ] : null)),
            'billing_address' => $this->billing_address,
            'shipping_address' => $this->shipping_address,
            'items_count' => $this->items_count,
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'coupon_code' => $this->coupon_code,
            'coupon_discount' => $this->coupon_discount,
            'shipping_method_name' => $this->shipping_method_name,
            'shipping_total' => $this->shipping_total,
            'shipping_tax' => $this->shipping_tax,
            'tax_total' => $this->tax_total,
            'prices_include_tax' => $this->prices_include_tax,
            'grand_total' => $this->grand_total,
            'amount_paid' => $this->amount_paid,
            'amount_refunded' => $this->amount_refunded,
            'balance_due' => $this->balanceDue(),
            'payments' => $this->whenLoaded('payments', fn (): array => PaymentResource::collection($this->payments)->resolve($request)),
            'shipments' => $this->whenLoaded('shipments', fn (): array => ShipmentResource::collection($this->shipments)->resolve($request)),
            'invoices' => $this->whenLoaded('invoices', fn (): array => InvoiceResource::collection($this->invoices)->resolve($request)),
            'returns' => $this->whenLoaded('returnRequests', fn (): array => ReturnRequestResource::collection($this->returnRequests)->resolve($request)),
            'cost_total' => $this->when($isAdmin, $this->cost_total),
            'gross_profit' => $this->when($isAdmin, fn (): string => $this->grossProfit()),
            'customer_note' => $this->customer_note,
            'can_cancel' => $this->when(! $isAdmin, fn (): bool => $this->isCancellableByCustomer()),
            'stock_released_at' => $this->when($isAdmin, $this->stock_released_at),
            'ip_address' => $this->when($isAdmin, $this->ip_address),
            'items' => $this->whenLoaded('items', fn (): array => OrderItemResource::collection($this->items)->resolve($request)),
            'status_history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(fn (OrderStatusHistory $entry): array => [
                'id' => $entry->id,
                'from_status' => $entry->from_status,
                'to_status' => $entry->to_status,
                'to_label' => $entry->to_status->label(),
                'note' => $entry->note,
                'by' => $isAdmin
                    ? ($entry->admin?->name ?? ($entry->user_id ? 'Customer' : 'System'))
                    : null,
                'created_at' => $entry->created_at,
            ])->all()),
            'notes' => $this->when($isAdmin, fn () => $this->whenLoaded('notes', fn () => $this->notes->map(fn (OrderNote $note): array => [
                'id' => $note->id,
                'body' => $note->body,
                'admin' => $note->admin?->name,
                'created_at' => $note->created_at,
            ])->all())),
            'placed_at' => $this->placed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
