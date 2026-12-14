<?php

namespace App\Services\Reports;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Enums\StockMovementType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnRequest;
use App\Services\Pricing\Money;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The money behind every order line of a period, as the basis of the dashboard and reports.
 *
 * Orders count as sales when they were placed in the period and were not cancelled or failed
 * (refunded orders count, with their refunds subtracted). All amounts are integer minor units.
 *
 * - Net revenue of a line is what the customer paid for it after product and coupon discounts,
 *   without tax, minus its share of refunds (also without tax). Shipping and tax are not product
 *   revenue.
 * - Refunds made for a return go to the returned lines (in proportion to their value); any other
 *   refund is spread over the order's lines and shipping in proportion to what is left of them.
 *   A refunded order is reversed in full.
 * - Cost uses the cost price recorded on the line when the order was placed. Units that came back
 *   into stock (returns and restocked cancellations) cost nothing.
 *
 * @phpstan-type LedgerOrder array{id: int, number: string, placed_at: CarbonInterface, status: OrderStatus, payment_method: string, user_id: int|null, customer_name: string, customer_email: string, coupon_id: int|null, coupon_code: string|null, gross: int, refunded: int, product_discount: int, coupon_discount: int, shipping: int, shipping_refund: int, tax: int, tax_refund: int, net: int, net_refund: int, cost: int, units: int, returned: int}
 * @phpstan-type LedgerLine array{order_id: int, product_id: int|null, variation_id: int|null, product_name: string, variation_label: string|null, sku: string|null, quantity: int, returned: int, restocked: int, gross: int, product_discount: int, coupon_discount: int, tax: int, net: int, refund: int, cost: int, has_cost: bool}
 */
class SalesLedger
{
    private const CHUNK = 200;

    /**
     * Statuses of orders that count as sales.
     *
     * @return list<OrderStatus>
     */
    public static function statuses(): array
    {
        return [...OrderStatus::counted(), OrderStatus::Refunded];
    }

    /**
     * Orders placed in the period that count as sales.
     *
     * @return Builder<Order>
     */
    public function orders(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return Order::query()
            ->whereBetween('placed_at', [$from, $to])
            ->whereIn('status', self::statuses());
    }

    /**
     * Call $callback once per order with the order's figures and its lines.
     *
     * @param  Closure(array<string, mixed>, list<array<string, mixed>>): void  $callback  receives LedgerOrder and list<LedgerLine>
     * @param  (Closure(Builder<Order>): mixed)|null  $scope  Narrow the orders further.
     */
    public function each(CarbonInterface $from, CarbonInterface $to, Closure $callback, ?Closure $scope = null): void
    {
        $this->orders($from, $to)
            ->when($scope !== null, fn (Builder $query) => $scope($query))
            ->with('items')
            ->chunkById(self::CHUNK, function (Collection $orders) use ($callback): void {
                $ids = $orders->modelKeys();
                $returns = ReturnRequest::query()
                    ->whereIn('order_id', $ids)
                    ->where('status', ReturnStatus::Completed)
                    ->with('items')
                    ->get()
                    ->groupBy('order_id');
                $restocked = $this->restockedUnits($ids);

                foreach ($orders as $order) {
                    /** @var Order $order */
                    [$facts, $lines] = $this->figures($order, $returns->get($order->id, new Collection)->all(), $restocked[$order->id] ?? []);
                    $callback($facts, $lines);
                }
            });
    }

    /**
     * @param  list<ReturnRequest>  $returns  The order's completed returns.
     * @param  array<string, int>  $restocked  Units back in stock by "product:variation".
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function figures(Order $order, array $returns, array $restocked): array
    {
        $inclusive = (bool) $order->prices_include_tax;
        $grand = Money::toMinor($order->grand_total);
        $lines = [];
        $paid = [];

        foreach ($order->items as $item) {
            /** @var OrderItem $item */
            $tax = Money::toMinor($item->tax_amount);
            $coupon = Money::toMinor($item->coupon_discount);
            $total = Money::toMinor($item->line_total);
            $paid[$item->id] = $total - $coupon + ($inclusive ? 0 : $tax);
            $key = $item->product_id.':'.($item->product_variation_id ?? 0);
            $back = min($item->quantity, $restocked[$key] ?? 0);
            $restocked[$key] = ($restocked[$key] ?? 0) - $back;

            $lines[$item->id] = [
                'order_id' => $order->id,
                'product_id' => $item->product_id,
                'variation_id' => $item->product_variation_id,
                'product_name' => $item->product_name,
                'variation_label' => $item->variation_label,
                'sku' => $item->sku,
                'quantity' => (int) $item->quantity,
                'returned' => 0,
                'restocked' => $back,
                'gross' => Money::toMinor($item->line_subtotal),
                'product_discount' => Money::toMinor($item->line_discount),
                'coupon_discount' => $coupon,
                'tax' => $tax,
                'net' => $total - $coupon - ($inclusive ? $tax : 0),
                'refund' => 0,
                'cost' => ($item->quantity - $back) * Money::toMinor($item->cost_price),
                'has_cost' => $item->cost_price !== null,
            ];
        }

        $refunded = $order->status === OrderStatus::Refunded ? $grand : min(Money::toMinor($order->amount_refunded), $grand);
        $lineRefunds = array_fill_keys(array_keys($lines), 0);
        $returnRefunds = 0;

        foreach ($returns as $return) {
            $weights = [];

            foreach ($return->items as $returnItem) {
                if (isset($lines[$returnItem->order_item_id])) {
                    $weights[$returnItem->order_item_id] = Money::toMinor($returnItem->refund_total);

                    if ($return->type === ReturnType::Return) {
                        $lines[$returnItem->order_item_id]['returned'] += (int) $returnItem->quantity;
                    }
                }
            }

            $amount = min(Money::toMinor($return->refund_amount), $refunded - $returnRefunds);

            if ($amount > 0) {
                foreach ($this->allocate($amount, $weights) as $id => $share) {
                    $lineRefunds[$id] += $share;
                }

                $returnRefunds += $amount;
            }
        }

        $itemsPaid = array_sum($paid);
        $shippingPaid = max(0, $grand - $itemsPaid);
        $weights = ['shipping' => $shippingPaid];

        foreach ($paid as $id => $amount) {
            $weights[$id] = max(0, $amount - $lineRefunds[$id]);
        }

        $shares = $this->allocate($refunded - $returnRefunds, $weights);
        $shippingRefund = $shares['shipping'] ?? 0;
        $netRefund = 0;
        $units = 0;
        $returned = 0;

        foreach ($lines as $id => &$line) {
            $refund = $lineRefunds[$id] + ($shares[$id] ?? 0);
            $line['refund'] = $paid[$id] > 0 ? (int) round($refund * $line['net'] / $paid[$id]) : 0;
            $line['returned'] = min($line['quantity'], max($line['returned'], $line['restocked']));
            $netRefund += $line['refund'];
            $units += $line['quantity'];
            $returned += $line['returned'];
        }

        unset($line);

        $shipping = Money::toMinor($order->shipping_total);
        $shippingTax = Money::toMinor($order->shipping_tax);
        $shippingRefundNet = $shipping + $shippingTax > 0 ? (int) round($shippingRefund * $shipping / ($shipping + $shippingTax)) : $shippingRefund;

        $facts = [
            'id' => $order->id,
            'number' => $order->order_number,
            'placed_at' => $order->placed_at,
            'status' => $order->status,
            'payment_method' => $order->payment_method,
            'user_id' => $order->user_id,
            'customer_name' => $order->customer_name,
            'customer_email' => strtolower($order->customer_email),
            'coupon_id' => $order->coupon_id,
            'coupon_code' => $order->coupon_code,
            'gross' => $grand,
            'refunded' => $refunded,
            'product_discount' => array_sum(array_column($lines, 'product_discount')),
            'coupon_discount' => Money::toMinor($order->coupon_discount),
            'shipping' => $shipping,
            'shipping_refund' => $shippingRefundNet,
            'tax' => Money::toMinor($order->tax_total),
            'tax_refund' => max(0, $refunded - $netRefund - $shippingRefundNet),
            'net' => array_sum(array_column($lines, 'net')),
            'net_refund' => $netRefund,
            'cost' => array_sum(array_column($lines, 'cost')),
            'units' => $units,
            'returned' => $returned,
        ];

        return [$facts, array_values($lines)];
    }

    /**
     * Units of each item that went back into stock from these orders (returns and restocked
     * cancellations or refunds), by order id and "product:variation".
     *
     * @param  list<int>  $orderIds
     * @return array<int, array<string, int>>
     */
    private function restockedUnits(array $orderIds): array
    {
        $units = [];

        DB::table('stock_movements')
            ->where('source_type', (new Order)->getMorphClass())
            ->whereIn('source_id', $orderIds)
            ->whereIn('type', [StockMovementType::Return->value, StockMovementType::Cancellation->value])
            ->groupBy('source_id', 'product_id', 'product_variation_id')
            ->selectRaw('source_id, product_id, product_variation_id, SUM(quantity) as units')
            ->get()
            ->each(function (object $row) use (&$units): void {
                $units[(int) $row->source_id][$row->product_id.':'.($row->product_variation_id ?? 0)] = max(0, (int) $row->units);
            });

        return $units;
    }

    /**
     * Split an amount over weighted keys without losing a minor unit (largest remainder first).
     * Without any weight, the whole amount goes to the first key.
     *
     * @param  array<int|string, int>  $weights
     * @return array<int|string, int>
     */
    private function allocate(int $amount, array $weights): array
    {
        $weights = array_filter($weights, fn (int $weight): bool => $weight > 0);
        $total = array_sum($weights);

        if ($amount <= 0) {
            return [];
        }

        if ($total === 0) {
            return [array_key_first($weights) ?? 'shipping' => $amount];
        }

        $shares = [];
        $remainders = [];

        foreach ($weights as $key => $weight) {
            $exact = $amount * $weight / $total;
            $shares[$key] = (int) floor($exact);
            $remainders[$key] = $exact - $shares[$key];
        }

        arsort($remainders);

        foreach (array_keys(array_slice($remainders, 0, $amount - array_sum($shares), true)) as $key) {
            $shares[$key]++;
        }

        return $shares;
    }
}
