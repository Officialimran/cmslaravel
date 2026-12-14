<?php

namespace App\Services\Reports;

use App\Enums\AdminPermission;
use App\Enums\OrderStatus;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryReportService;
use App\Services\Pricing\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the store dashboard, calculated from the orders, products, customers and stock in
 * the database (see SalesLedger for how revenue, refunds, cost and profit are counted).
 *
 * Amounts are decimal strings in the store currency.
 */
class EcommerceDashboardService
{
    /**
     * Order statuses shown together on the dashboard.
     *
     * @var array<string, list<OrderStatus>>
     */
    private const STATUS_GROUPS = [
        'pending' => [OrderStatus::Pending],
        'processing' => [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::OnHold, OrderStatus::Shipped],
        'completed' => [OrderStatus::Delivered],
        'cancelled' => [OrderStatus::Cancelled, OrderStatus::Failed],
        'refunded' => [OrderStatus::Refunded],
    ];

    public function __construct(
        private readonly SalesLedger $ledger,
        private readonly InventoryReportService $inventory,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(ReportPeriod $period, Admin $admin): array
    {
        $current = $this->sales($period, true);
        $previous = $this->sales($period->previous(), false);
        $statuses = $this->statusCounts($period);
        $stock = $this->inventory->summary();

        return [
            'period' => $period->toArray(),
            'stats' => [
                'revenue' => $this->money($current['totals']['gross'] - $current['totals']['refunded']),
                'sales' => $this->money($current['totals']['gross']),
                'orders' => array_sum($statuses),
                'sales_orders' => $current['totals']['orders'],
                'units' => $current['totals']['units'] - $current['totals']['returned'],
                'average_order' => $this->money($current['totals']['orders'] > 0 ? intdiv($current['totals']['gross'], $current['totals']['orders']) : 0),
                'refunds' => $this->money($current['totals']['refunded']),
                'discounts' => $this->money($current['totals']['product_discount'] + $current['totals']['coupon_discount']),
                'profit' => $this->money($current['totals']['net'] - $current['totals']['net_refund'] - $current['totals']['cost']),
                'products' => Product::query()->count(),
                'customers' => User::query()->count(),
                'new_customers' => User::query()->whereBetween('created_at', [$period->from, $period->to])->count(),
                'low_stock' => $stock['low_stock'],
                'out_of_stock' => $stock['out_of_stock'],
                ...$statuses,
            ],
            'previous' => [
                'revenue' => $this->money($previous['totals']['gross'] - $previous['totals']['refunded']),
                'sales' => $this->money($previous['totals']['gross']),
                'orders' => $previous['totals']['orders'],
                'profit' => $this->money($previous['totals']['net'] - $previous['totals']['net_refund'] - $previous['totals']['cost']),
                'discounts' => $this->money($previous['totals']['product_discount'] + $previous['totals']['coupon_discount']),
            ],
            'series' => $current['series'],
            'monthly' => $this->monthly($period->to),
            'yearly' => $this->yearly($period->to),
            'best_sellers' => $current['best_sellers'],
            'top_revenue' => $current['top_revenue'],
            'discounts' => [
                'product' => $this->money($current['totals']['product_discount']),
                'coupon' => $this->money($current['totals']['coupon_discount']),
                'rate' => $current['totals']['list_price'] > 0 ? round(($current['totals']['product_discount'] + $current['totals']['coupon_discount']) * 100 / $current['totals']['list_price'], 1) : 0.0,
                'coupon_orders' => $current['totals']['coupon_orders'],
                'top_coupons' => $this->topCoupons($period),
            ],
            'profit' => [
                'revenue' => $this->money($current['totals']['net'] - $current['totals']['net_refund']),
                'cost' => $this->money($current['totals']['cost']),
                'profit' => $this->money($current['totals']['net'] - $current['totals']['net_refund'] - $current['totals']['cost']),
                'margin' => $current['totals']['net'] - $current['totals']['net_refund'] > 0
                    ? round(($current['totals']['net'] - $current['totals']['net_refund'] - $current['totals']['cost']) * 100 / ($current['totals']['net'] - $current['totals']['net_refund']), 1)
                    : 0.0,
                'shipping' => $this->money($current['totals']['shipping'] - $current['totals']['shipping_refund']),
                'tax' => $this->money($current['totals']['tax'] - $current['totals']['tax_refund']),
            ],
            'inventory' => $admin->can(AdminPermission::InventoryView->value) ? [
                ...$stock,
                'warehouses' => array_map(
                    fn (array $warehouse): array => ['name' => $warehouse['name'], 'units' => $warehouse['units'], 'cost_value' => $warehouse['cost_value']],
                    $this->inventory->report(Carbon::instance($period->from), Carbon::instance($period->to))['warehouses'],
                ),
            ] : null,
            'recent_orders' => $admin->can(AdminPermission::OrdersView->value) ? $this->recentOrders() : null,
            'recent_customers' => $admin->can(AdminPermission::CustomersView->value) ? $this->recentCustomers() : null,
        ];
    }

    /**
     * Totals of the period; with $details, also per group and per product.
     *
     * @return array{totals: array<string, int>, series: list<array<string, mixed>>, best_sellers: list<array<string, mixed>>, top_revenue: list<array<string, mixed>>}
     */
    private function sales(ReportPeriod $period, bool $details): array
    {
        $fields = ['units', 'returned', 'gross', 'product_discount', 'coupon_discount', 'refunded', 'net', 'net_refund', 'shipping', 'shipping_refund', 'tax', 'tax_refund', 'cost'];
        $totals = array_fill_keys([...$fields, 'orders', 'coupon_orders', 'list_price'], 0);
        $series = [];
        $products = [];

        if ($details) {
            foreach ($period->buckets() as $bucket => $label) {
                $series[$bucket] = ['label' => $label, 'orders' => 0, 'gross' => 0, 'revenue' => 0, 'profit' => 0, 'product_discount' => 0, 'coupon_discount' => 0];
            }
        }

        $this->ledger->each($period->from, $period->to, function (array $order, array $lines) use (&$totals, &$series, &$products, $fields, $details, $period): void {
            $totals['orders']++;
            $totals['coupon_orders'] += $order['coupon_discount'] > 0 ? 1 : 0;
            $totals['list_price'] += array_sum(array_column($lines, 'gross'));

            foreach ($fields as $field) {
                $totals[$field] += $order[$field];
            }

            if (! $details) {
                return;
            }

            $bucket = $period->bucket($order['placed_at']);
            $series[$bucket] ??= ['label' => $bucket, 'orders' => 0, 'gross' => 0, 'revenue' => 0, 'profit' => 0, 'product_discount' => 0, 'coupon_discount' => 0];
            $series[$bucket]['orders']++;
            $series[$bucket]['gross'] += $order['gross'];
            $series[$bucket]['revenue'] += $order['gross'] - $order['refunded'];
            $series[$bucket]['profit'] += $order['net'] - $order['net_refund'] - $order['cost'];
            $series[$bucket]['product_discount'] += $order['product_discount'];
            $series[$bucket]['coupon_discount'] += $order['coupon_discount'];

            foreach ($lines as $line) {
                $key = $line['product_id'] ?? $line['product_name'];
                $products[$key] ??= ['product_id' => $line['product_id'], 'name' => $line['product_name'], 'units' => 0, 'revenue' => 0];
                $products[$key]['units'] += $line['quantity'] - $line['returned'];
                $products[$key]['revenue'] += $line['net'] - $line['refund'];
            }
        });

        $present = fn (array $product): array => [...$product, 'revenue' => $this->money($product['revenue'])];
        $bestSellers = $products;
        usort($bestSellers, fn (array $a, array $b): int => [$b['units'], $b['revenue']] <=> [$a['units'], $a['revenue']]);
        $topRevenue = $products;
        usort($topRevenue, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        return [
            'totals' => $totals,
            'series' => array_values(array_map(fn (array $group): array => [
                'label' => $group['label'],
                'orders' => $group['orders'],
                'sales' => $this->money($group['gross']),
                'revenue' => $this->money($group['revenue']),
                'profit' => $this->money($group['profit']),
                'product_discounts' => $this->money($group['product_discount']),
                'coupon_discounts' => $this->money($group['coupon_discount']),
            ], $series)),
            'best_sellers' => array_map($present, array_slice(array_filter($bestSellers, fn (array $product): bool => $product['units'] > 0), 0, 5)),
            'top_revenue' => array_map($present, array_slice(array_filter($topRevenue, fn (array $product): bool => $product['revenue'] > 0), 0, 5)),
        ];
    }

    /**
     * Orders placed in the period by status group.
     *
     * @return array<string, int>
     */
    private function statusCounts(ReportPeriod $period): array
    {
        $counts = Order::query()
            ->whereBetween('placed_at', [$period->from, $period->to])
            ->toBase()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $groups = [];

        foreach (self::STATUS_GROUPS as $group => $statuses) {
            $groups["{$group}_orders"] = array_sum(array_map(fn (OrderStatus $status): int => (int) ($counts[$status->value] ?? 0), $statuses));
        }

        return $groups;
    }

    /**
     * Sales and revenue of the 12 months up to the given date.
     *
     * @return list<array{label: string, orders: int, sales: string, revenue: string}>
     */
    private function monthly(CarbonImmutable $end): array
    {
        $start = $end->startOfMonth()->subMonths(11);
        $rows = $this->totalsBy('YEAR(placed_at) * 100 + MONTH(placed_at)', $start, $end->endOfMonth());
        $months = [];

        for ($month = $start; $month->lte($end); $month = $month->addMonth()) {
            $row = $rows[(int) $month->format('Ym')] ?? null;
            $months[] = $this->periodRow($month->format('M Y'), $row);
        }

        return $months;
    }

    /**
     * Sales and revenue of the five years up to the given date.
     *
     * @return list<array{label: string, orders: int, sales: string, revenue: string}>
     */
    private function yearly(CarbonImmutable $end): array
    {
        $start = $end->startOfYear()->subYears(4);
        $rows = $this->totalsBy('YEAR(placed_at)', $start, $end->endOfYear());
        $years = [];

        for ($year = $start; $year->lte($end); $year = $year->addYear()) {
            $years[] = $this->periodRow($year->format('Y'), $rows[(int) $year->format('Y')] ?? null);
        }

        return $years;
    }

    /**
     * @return array<int, object>
     */
    private function totalsBy(string $expression, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('orders')
            ->whereBetween('placed_at', [$from, $to])
            ->whereIn('status', array_map(fn (OrderStatus $status): string => $status->value, SalesLedger::statuses()))
            ->groupByRaw($expression)
            ->selectRaw("{$expression} as bucket, COUNT(*) as orders, COALESCE(SUM(grand_total), 0) as sales")
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN grand_total WHEN amount_refunded > grand_total THEN grand_total ELSE amount_refunded END), 0) as refunded', [OrderStatus::Refunded->value])
            ->get()
            ->keyBy(fn (object $row): int => (int) $row->bucket)
            ->all();
    }

    /**
     * @return array{label: string, orders: int, sales: string, revenue: string}
     */
    private function periodRow(string $label, ?object $row): array
    {
        $sales = Money::toMinor($row->sales ?? 0);

        return [
            'label' => $label,
            'orders' => (int) ($row->orders ?? 0),
            'sales' => $this->money($sales),
            'revenue' => $this->money($sales - Money::toMinor($row->refunded ?? 0)),
        ];
    }

    /**
     * @return list<array{code: string, uses: int, discount: string}>
     */
    private function topCoupons(ReportPeriod $period): array
    {
        return DB::table('coupon_usages')
            ->join('orders', 'orders.id', '=', 'coupon_usages.order_id')
            ->leftJoin('coupons', 'coupons.id', '=', 'coupon_usages.coupon_id')
            ->whereBetween('orders.placed_at', [$period->from, $period->to])
            ->whereIn('orders.status', array_map(fn (OrderStatus $status): string => $status->value, SalesLedger::statuses()))
            ->groupBy('coupon_usages.coupon_id', 'coupons.code')
            ->selectRaw('coupons.code, COUNT(*) as uses, COALESCE(SUM(coupon_usages.discount), 0) as discount')
            ->orderByDesc('uses')
            ->limit(4)
            ->get()
            ->map(fn (object $row): array => ['code' => (string) ($row->code ?? 'Deleted coupon'), 'uses' => (int) $row->uses, 'discount' => $this->money(Money::toMinor($row->discount))])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentOrders(): array
    {
        return Order::query()
            ->latest('placed_at')
            ->limit(8)
            ->get(['id', 'order_number', 'customer_name', 'status', 'payment_status', 'grand_total', 'currency', 'items_count', 'placed_at'])
            ->map(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'payment_status' => $order->payment_status->value,
                'grand_total' => (string) $order->grand_total,
                'currency' => $order->currency,
                'items_count' => (int) $order->items_count,
                'placed_at' => $order->placed_at->toIso8601String(),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentCustomers(): array
    {
        return User::query()
            ->latest('id')
            ->limit(6)
            ->withCount('orders')
            ->get(['id', 'name', 'email', 'created_at'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'orders_count' => (int) $user->orders_count,
                'created_at' => $user->created_at?->toIso8601String(),
            ])
            ->all();
    }

    private function money(int $minor): string
    {
        return Money::fromMinor($minor);
    }
}
