<?php

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\CustomerActivityType;
use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnRequest;
use App\Models\ReturnRequestItem;
use App\Models\User;
use App\Notifications\ReturnRequestedNotification;
use App\Notifications\ReturnStatusNotification;
use App\Services\Pricing\Money;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Returns and refund requests.
 *
 * Every change locks the order row first (the same lock payments and status changes take), so a
 * unit can only be claimed by one open return and a return can only be refunded once. What the
 * returned units are worth is worked out from the order's price snapshots; the refund itself goes
 * through PaymentService, which never pays back more than was received.
 */
class ReturnService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly PaymentService $payments,
        private readonly OrderService $orders,
        private readonly CustomerService $customers,
        private readonly StoreSettingsService $settings,
        private readonly StoreNotifier $notifier,
    ) {}

    /**
     * Each order line with how many units can still be returned (units in open or completed
     * returns are taken).
     *
     * @return Collection<int, array{item: OrderItem, returnable: int}>
     */
    public function returnableItems(Order $order): Collection
    {
        $claimed = $this->claimed($order);

        return $order->items()->get()->map(fn (OrderItem $item): array => [
            'item' => $item,
            'returnable' => max(0, $item->quantity - ($claimed[$item->id] ?? 0)),
        ]);
    }

    /**
     * Why the customer cannot ask for a return of this order (null when they can).
     */
    public function customerIssue(Order $order): ?string
    {
        if (! $this->settings->get('returns_enabled')) {
            return 'We are not accepting return requests online at the moment. Please contact us.';
        }

        if ($order->status !== OrderStatus::Delivered) {
            return 'Only delivered orders can be returned.';
        }

        $window = $this->settings->returnWindowDays();
        $deliveredAt = $this->deliveredAt($order);

        if ($window > 0 && $deliveredAt !== null && $deliveredAt->copy()->addDays($window)->isPast()) {
            return "The {$window}-day return period for this order has ended.";
        }

        return null;
    }

    /**
     * When the order was marked as delivered.
     */
    public function deliveredAt(Order $order): ?Carbon
    {
        $at = $order->statusHistory()->reorder()->where('to_status', OrderStatus::Delivered)->latest('created_at')->value('created_at');

        return $at !== null ? Carbon::parse($at) : null;
    }

    /**
     * Open a return. Customers can only return delivered orders within the return period; staff
     * can also open returns for shipped orders, and their returns start approved.
     *
     * @param  array{type: string, reason: string, customer_note?: string|null, admin_note?: string|null, items: list<array{order_item_id: int, quantity: int}>}  $data
     *
     * @throws ActionNotAllowedException when the customer may not return this order.
     * @throws ValidationException when an item cannot be returned in that quantity.
     */
    public function create(Order $order, array $data, ?User $customer = null, ?Admin $admin = null): ReturnRequest
    {
        if ($admin === null && ($issue = $this->customerIssue($order)) !== null) {
            throw new ActionNotAllowedException($issue);
        }

        return DB::transaction(function () use ($order, $data, $customer, $admin): ReturnRequest {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($admin !== null && ! in_array($locked->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
                throw ValidationException::withMessages(['items' => 'Only shipped or delivered orders can have returns.']);
            }

            $lines = $this->priceLines($locked, $data['items']);
            $status = $admin !== null ? ReturnStatus::Approved : ReturnStatus::Requested;

            $return = $locked->returnRequests()->create([
                'return_number' => 'TMP-'.Str::random(24),
                'user_id' => $locked->user_id,
                'type' => $data['type'],
                'status' => $status,
                'reason' => $data['reason'],
                'customer_note' => $data['customer_note'] ?? null,
                'admin_note' => $data['admin_note'] ?? null,
                'currency' => $locked->currency,
                'items_total' => Money::fromMinor(array_sum(array_column($lines, 'refund_minor'))),
                'admin_id' => $admin?->id,
                'approved_at' => $admin !== null ? now() : null,
            ]);
            $return->forceFill(['return_number' => sprintf('RET-%06d', $return->id)])->save();

            foreach ($lines as $line) {
                $return->items()->create([
                    'order_item_id' => $line['order_item_id'],
                    'quantity' => $line['quantity'],
                    'refund_total' => Money::fromMinor($line['refund_minor']),
                ]);
            }

            $return->events()->create([
                'to_status' => $status,
                'note' => $admin !== null ? 'Return opened by staff.' : 'Return requested by the customer.',
                'admin_id' => $admin?->id,
                'user_id' => $customer?->id,
                'created_at' => now(),
            ]);

            if ($customer !== null) {
                $this->customers->log($customer, CustomerActivityType::ReturnRequested, "Asked to return items of order {$locked->order_number} ({$return->return_number}).", ['order_id' => $locked->id, 'return_request_id' => $return->id]);
                $this->notifier->staff(AdminPermission::ReturnsView, new ReturnRequestedNotification($return));
            }

            $this->notifier->customer($locked, new ReturnStatusNotification($return));

            return $return;
        });
    }

    /**
     * @throws ValidationException
     */
    public function approve(ReturnRequest $return, Admin $admin, ?string $note = null): ReturnRequest
    {
        return $this->transition($return, ReturnStatus::Approved, $admin, null, $note, function (ReturnRequest $locked): void {
            $locked->approved_at = now();
        });
    }

    /**
     * @throws ValidationException
     */
    public function reject(ReturnRequest $return, Admin $admin, ?string $note = null): ReturnRequest
    {
        return $this->transition($return, ReturnStatus::Rejected, $admin, null, $note, function (ReturnRequest $locked): void {
            $locked->closed_at = now();
        });
    }

    /**
     * Customers can cancel their request until it is approved; staff until it is completed.
     *
     * @throws ActionNotAllowedException|ValidationException
     */
    public function cancel(ReturnRequest $return, ?Admin $admin = null, ?User $customer = null, ?string $note = null): ReturnRequest
    {
        if ($admin === null && $return->status !== ReturnStatus::Requested) {
            throw new ActionNotAllowedException('This return has already been processed and can no longer be cancelled. Please contact us.');
        }

        return $this->transition($return, ReturnStatus::Cancelled, $admin, $customer, $note, function (ReturnRequest $locked): void {
            $locked->closed_at = now();
        });
    }

    /**
     * The returned parcel arrived. Units in $restock (order item id => quantity) go back into
     * stock, into the warehouses they were sold from.
     *
     * @param  array<int, int>  $restock
     *
     * @throws ValidationException
     */
    public function receive(ReturnRequest $return, Admin $admin, array $restock = [], ?string $note = null): ReturnRequest
    {
        if ($return->type === ReturnType::RefundOnly) {
            throw ValidationException::withMessages(['status' => 'Nothing is sent back for a refund-only request.']);
        }

        return $this->transition($return, ReturnStatus::Received, $admin, null, $note, function (ReturnRequest $locked, Order $order) use ($restock, $admin): void {
            $total = 0;

            foreach ($locked->items()->with(['orderItem.product', 'orderItem.variation'])->get() as $item) {
                /** @var ReturnRequestItem $item */
                $wanted = (int) ($restock[$item->order_item_id] ?? 0);

                if ($wanted < 0 || $wanted > $item->quantity) {
                    throw ValidationException::withMessages(["restock.{$item->order_item_id}" => "Restock between 0 and {$item->quantity} units of {$item->orderItem->product_name}."]);
                }

                $product = $item->orderItem->product;
                $variation = $item->orderItem->variation;

                // The product or its variation was deleted since: there is nothing to put the units back on.
                if ($wanted === 0 || $product === null || ($item->orderItem->product_variation_id !== null && $variation === null)) {
                    continue;
                }

                $units = $this->inventory->restockReturn($order, $product, $variation, $wanted, [
                    'admin' => $admin,
                    'reason' => 'Customer return',
                    'reference' => $locked->return_number,
                ]);

                $item->forceFill(['restocked_quantity' => $units])->save();
                $total += $units;
            }

            $locked->restocked_quantity = $total;
            $locked->received_at = now();
        });
    }

    /**
     * Finish the return and pay the money back. The amount defaults to what the returned items
     * were paid for; it may be lowered (partial refund) or raised (e.g. to include shipping), but
     * never above what the order has left to refund. When every item of a fully refunded order
     * has come back, the order is marked as refunded.
     *
     * @param  array{amount?: string|int|float|null, transaction_id?: string|null, note?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function complete(ReturnRequest $return, Admin $admin, array $data = []): ReturnRequest
    {
        return $this->transition($return, ReturnStatus::Completed, $admin, null, $data['note'] ?? null, function (ReturnRequest $locked, Order $order) use ($admin, $data): void {
            $amount = Money::fromMinor(Money::toMinor($data['amount'] ?? $locked->items_total));

            if (bccomp($amount, '0', 2) < 0) {
                throw ValidationException::withMessages(['amount' => 'The refund cannot be negative.']);
            }

            if (bccomp($amount, '0', 2) > 0) {
                $payment = $this->payments->refund($order, [
                    'amount' => $amount,
                    'transaction_id' => $data['transaction_id'] ?? null,
                    'note' => "Return {$locked->return_number}".(! empty($data['note']) ? ": {$data['note']}" : ''),
                ], $admin, $locked);
                $locked->payment_id = $payment->id;
                $order->refresh();
            }

            $locked->refund_amount = $amount;
            $locked->completed_at = now();
            $locked->closed_at = now();
            $locked->save();

            if ($order->status === OrderStatus::Delivered && bccomp($order->refundableAmount(), '0', 2) === 0 && $this->everythingReturned($order, $locked->id)) {
                $this->orders->changeStatus($order, OrderStatus::Refunded, $admin, "All items were returned ({$locked->return_number}).", false);
            }
        });
    }

    /**
     * Change a return's status with the order and the return locked, record the step in its
     * history and tell the customer.
     *
     * @param  Closure(ReturnRequest, Order): void|null  $apply  Extra work done before the status is saved.
     *
     * @throws ValidationException when the return cannot move to that status.
     */
    private function transition(ReturnRequest $return, ReturnStatus $to, ?Admin $admin, ?User $customer, ?string $note, ?Closure $apply = null): ReturnRequest
    {
        return DB::transaction(function () use ($return, $to, $admin, $customer, $note, $apply): ReturnRequest {
            /** @var Order $order */
            $order = Order::query()->whereKey($return->order_id)->lockForUpdate()->firstOrFail();
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()->whereKey($return->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $from->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'status' => $from->isFinal()
                        ? "This return is {$from->label()} and can no longer change."
                        : "A return that is {$from->label()} cannot be marked as {$to->label()}.",
                ]);
            }

            if ($apply !== null) {
                $apply($locked, $order);
            }

            $locked->status = $to;
            $locked->admin_id = $admin?->id ?? $locked->admin_id;
            $locked->save();

            $locked->events()->create([
                'from_status' => $from,
                'to_status' => $to,
                'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 1000) : null,
                'admin_id' => $admin?->id,
                'user_id' => $customer?->id,
                'created_at' => now(),
            ]);

            $this->notifier->customer($order, new ReturnStatusNotification($locked, $to === ReturnStatus::Rejected ? $note : null));

            return $return->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Check the requested lines against what is still returnable and work out what each is worth.
     *
     * A line's paid total (after discounts and coupon, with tax) is shared across its units so that
     * all returns of the line together add up to exactly the paid total.
     *
     * @param  list<array{order_item_id: int, quantity: int}>  $requested
     * @return list<array{order_item_id: int, quantity: int, refund_minor: int}>
     *
     * @throws ValidationException
     */
    private function priceLines(Order $order, array $requested): array
    {
        $items = $order->items()->get()->keyBy('id');
        $claimed = $this->claimed($order);
        $lines = [];
        $seen = [];

        foreach ($requested as $index => $row) {
            $item = $items->get((int) $row['order_item_id']);
            $quantity = (int) $row['quantity'];

            if ($item === null || isset($seen[$item->id])) {
                throw ValidationException::withMessages(["items.{$index}.order_item_id" => 'Choose each item of this order once.']);
            }

            $seen[$item->id] = true;
            $taken = $claimed[$item->id] ?? 0;
            $left = $item->quantity - $taken;

            if ($quantity < 1 || $quantity > $left) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => $left > 0
                    ? "Only {$left} of {$item->product_name} can be returned."
                    : "{$item->product_name} has already been returned."]);
            }

            $paid = Money::toMinor($item->paidTotal($order->prices_include_tax));
            $share = fn (int $units): int => intdiv($paid * $units * 2 + $item->quantity, $item->quantity * 2);

            $lines[] = [
                'order_item_id' => $item->id,
                'quantity' => $quantity,
                'refund_minor' => $share($taken + $quantity) - $share($taken),
            ];
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'Choose at least one item to return.']);
        }

        return $lines;
    }

    /**
     * Units per order item already in open or completed returns.
     *
     * @return array<int, int>
     */
    private function claimed(Order $order): array
    {
        return ReturnRequestItem::query()
            ->whereHas('returnRequest', fn ($query) => $query->where('order_id', $order->id)->whereIn('status', ReturnStatus::open()))
            ->selectRaw('order_item_id, SUM(quantity) as units')
            ->groupBy('order_item_id')
            ->pluck('units', 'order_item_id')
            ->map(fn (mixed $units): int => (int) $units)
            ->all();
    }

    /**
     * Whether every unit of the order is in a completed return (counting the one being completed).
     */
    private function everythingReturned(Order $order, int $completingId): bool
    {
        $returned = ReturnRequestItem::query()
            ->whereHas('returnRequest', fn ($query) => $query
                ->where('order_id', $order->id)
                ->where(fn ($query) => $query->where('status', ReturnStatus::Completed)->orWhere('id', $completingId)))
            ->selectRaw('order_item_id, SUM(quantity) as units')
            ->groupBy('order_item_id')
            ->pluck('units', 'order_item_id');

        return $order->items()->get()->every(fn (OrderItem $item): bool => (int) ($returned[$item->id] ?? 0) >= $item->quantity);
    }
}
