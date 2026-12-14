<?php

namespace App\Services;

use App\Enums\CustomerActivityType;
use App\Enums\OrderStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderNote;
use App\Models\User;
use App\Notifications\OrderStatusNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Order lifecycle after checkout: status changes (with history and stock release) and
 * internal notes. Prices and totals of a placed order are never recalculated.
 */
class OrderService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly CustomerService $customers,
        private readonly CouponService $coupons,
        private readonly PaymentService $payments,
        private readonly InvoiceService $invoices,
        private readonly StoreNotifier $notifier,
    ) {}

    /**
     * Move an order to a new status.
     *
     * Cancelling, failing or refunding can put the items back into the warehouses they came from
     * ($restock; by default yes for cancelled and failed orders, no for refunds). Stock is only
     * ever released once per order. Cancelled and failed orders give their coupon use back;
     * delivering a cash on delivery order records the collected cash (when the store setting is on).
     *
     * @throws ValidationException when the order cannot move to that status.
     */
    public function changeStatus(Order $order, OrderStatus $status, ?Admin $admin = null, ?string $note = null, ?bool $restock = null, ?User $byCustomer = null): Order
    {
        return DB::transaction(function () use ($order, $status, $admin, $note, $restock, $byCustomer): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $from->canTransitionTo($status)) {
                throw ValidationException::withMessages([
                    'status' => $from->isFinal()
                        ? "This order is {$from->label()} and can no longer change status."
                        : "A {$from->label()} order cannot be marked as {$status->label()}.",
                ]);
            }

            $restock ??= $status->restocksByDefault();
            $released = 0;

            if ($status->releasesStock() && $restock && $locked->stock_released_at === null) {
                $released = $this->inventory->releaseFor($locked, [
                    'admin' => $admin,
                    'reason' => "Order {$status->label()}",
                    'reference' => $locked->order_number,
                ]);
                $locked->stock_released_at = now();
            }

            $locked->status = $status;
            $locked->save();

            if (in_array($status, [OrderStatus::Cancelled, OrderStatus::Failed], true)) {
                $this->coupons->release($locked);
            }

            if ($status === OrderStatus::Delivered) {
                $this->payments->collectOnDelivery($locked, $admin);
            }

            $this->invoices->syncStatus($locked);

            $locked->statusHistory()->create([
                'from_status' => $from,
                'to_status' => $status,
                'admin_id' => $admin?->id,
                'user_id' => $byCustomer?->id,
                'note' => $this->historyNote($note, $released),
            ]);

            if ($status === OrderStatus::Cancelled && $locked->customer !== null) {
                $this->customers->log($locked->customer, CustomerActivityType::OrderCancelled, "Order {$locked->order_number} was cancelled".($byCustomer ? ' by the customer.' : '.'), ['order_id' => $locked->id], $admin);
            }

            $this->notifier->customer($locked, new OrderStatusNotification($locked, $status));

            return $order->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * A customer cancelling their own order from their account.
     *
     * @throws ActionNotAllowedException when the order is past the point customers may cancel.
     */
    public function cancelByCustomer(Order $order, User $customer, ?string $reason = null): Order
    {
        if (! $order->isCancellableByCustomer()) {
            throw new ActionNotAllowedException('This order can no longer be cancelled. Please contact us for help.');
        }

        return $this->changeStatus($order, OrderStatus::Cancelled, null, trim('Cancelled by the customer. '.($reason ?? '')), true, $customer);
    }

    public function addNote(Order $order, Admin $admin, string $body): OrderNote
    {
        return $order->notes()->create(['admin_id' => $admin->id, 'body' => $body]);
    }

    private function historyNote(?string $note, int $released): ?string
    {
        $parts = array_filter([
            $note !== null ? trim($note) : null,
            $released > 0 ? "{$released} ".str('unit')->plural($released).' returned to stock.' : null,
        ]);

        return $parts !== [] ? mb_substr(implode(' ', $parts), 0, 500) : null;
    }
}
