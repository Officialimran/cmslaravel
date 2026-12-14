<?php

namespace App\Services\Reports;

use App\Enums\AdminPermission;
use App\Enums\OrderStatus;
use App\Enums\PaymentTransactionStatus;
use App\Enums\PaymentTransactionType;
use App\Models\Admin;
use App\Models\Order;
use App\Models\User;
use App\Services\InventoryReportService;
use App\Services\Pricing\Money;
use App\Services\TaxService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sales, revenue, product, customer, inventory, tax, coupon, payment, refund, discount and profit
 * reports, calculated from the orders, payments and stock records of a period.
 *
 * Every report has the same shape: summary figures, one or more tables (columns with a type, rows,
 * totals) and, for reports over time, the columns to chart. Amounts are decimal strings ("12.50")
 * in the store currency; percentages are numbers with one decimal.
 *
 * @phpstan-type Column array{key: string, label: string, type: string}
 * @phpstan-type Table array{title: string|null, columns: list<Column>, rows: list<array<string, mixed>>, totals: array<string, mixed>|null}
 * @phpstan-type Report array{key: string, title: string, description: string, period: array{from: string, to: string, group: string}, periodic: bool, summary: list<array{label: string, value: mixed, type: string}>, tables: list<Table>, chart: array{type: string, x: string, series: list<string>}|null, notes: list<string>}
 */
class ReportService
{
    /**
     * Report key => [title, description, section, permission of the module it reports on, grouped over time].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: AdminPermission, 4: bool}>
     */
    private const REPORTS = [
        'sales' => ['Sales', 'Orders, units, discounts and refunds over time.', 'Sales', AdminPermission::OrdersView, true],
        'revenue' => ['Revenue', 'What the store earned over time, split into products, shipping and tax, with cost and profit.', 'Sales', AdminPermission::OrdersView, true],
        'orders' => ['Orders', 'Orders by status and by payment method, including cancelled and failed ones.', 'Sales', AdminPermission::OrdersView, false],
        'discounts' => ['Discounts', 'Product (sale price) and coupon discounts over time.', 'Sales', AdminPermission::OrdersView, true],
        'coupons' => ['Coupon usage', 'How often each coupon was used, the discount it gave and the sales it brought.', 'Sales', AdminPermission::CouponsView, false],
        'tax' => ['Tax', 'Tax collected by rate, for filing returns.', 'Sales', AdminPermission::TaxView, false],
        'products' => ['Product performance', 'Units, returns and revenue of every product sold.', 'Products', AdminPermission::ProductsView, false],
        'variations' => ['Variation performance', 'Units, returns and revenue of every color and size sold.', 'Products', AdminPermission::ProductsView, false],
        'best-sellers' => ['Best-selling products', 'The 50 products sold most (after returns).', 'Products', AdminPermission::ProductsView, false],
        'product-profit' => ['Profit by product', 'Net revenue, cost and profit of every product.', 'Profit', AdminPermission::ProductsView, false],
        'variation-profit' => ['Profit by variation', 'Net revenue, cost and profit of every color and size.', 'Profit', AdminPermission::ProductsView, false],
        'customers' => ['Customers', 'What each customer (registered or guest) ordered and spent.', 'Customers', AdminPermission::CustomersView, false],
        'payments' => ['Payments', 'Money received and refunded by payment method.', 'Payments', AdminPermission::PaymentsView, false],
        'refunds' => ['Refunds', 'Every refund made in the period.', 'Payments', AdminPermission::PaymentsView, false],
        'inventory' => ['Inventory', 'Stock and stock value per warehouse, and stock movements in the period.', 'Inventory', AdminPermission::InventoryView, false],
        'low-stock' => ['Low stock', 'Items that are low or out of stock now.', 'Inventory', AdminPermission::InventoryView, false],
    ];

    /**
     * Reports listed under each of these on their own: the rest need the orders permission too.
     *
     * @var list<string>
     */
    private const STANDALONE = ['inventory', 'low-stock', 'tax', 'payments', 'refunds', 'coupons', 'customers'];

    public function __construct(
        private readonly SalesLedger $ledger,
        private readonly TaxService $tax,
        private readonly InventoryReportService $inventory,
    ) {}

    /**
     * The reports the admin may open, grouped by section.
     *
     * @return list<array{section: string, reports: list<array{key: string, title: string, description: string}>}>
     */
    public function catalogue(Admin $admin): array
    {
        $sections = [];

        foreach (self::REPORTS as $key => [$title, $description, $section]) {
            if ($this->allows($admin, $key)) {
                $sections[$section][] = ['key' => $key, 'title' => $title, 'description' => $description];
            }
        }

        return array_map(fn (string $section, array $reports): array => ['section' => $section, 'reports' => $reports], array_keys($sections), $sections);
    }

    public function exists(string $key): bool
    {
        return isset(self::REPORTS[$key]);
    }

    /**
     * Whether the admin may see this report: reports access plus the module it reports on.
     */
    public function allows(Admin $admin, string $key): bool
    {
        if (! isset(self::REPORTS[$key]) || ! $admin->can(AdminPermission::ReportsView->value) || ! $admin->can(self::REPORTS[$key][3]->value)) {
            return false;
        }

        return in_array($key, self::STANDALONE, true) || $admin->can(AdminPermission::OrdersView->value);
    }

    /**
     * @return array<string, mixed> Report
     */
    public function run(string $key, ReportPeriod $period): array
    {
        [$title, $description, , , $periodic] = self::REPORTS[$key];

        $report = match ($key) {
            'sales' => $this->sales($period),
            'revenue' => $this->revenue($period),
            'orders' => $this->orders($period),
            'discounts' => $this->discounts($period),
            'coupons' => $this->coupons($period),
            'tax' => $this->taxReport($period),
            'products' => $this->products($period, false),
            'variations' => $this->products($period, true),
            'best-sellers' => $this->bestSellers($period),
            'product-profit' => $this->profit($period, false),
            'variation-profit' => $this->profit($period, true),
            'customers' => $this->customers($period),
            'payments' => $this->payments($period),
            'refunds' => $this->refunds($period),
            'inventory' => $this->inventoryReport($period),
            'low-stock' => $this->lowStock(),
        };

        return [
            'key' => $key,
            'title' => $title,
            'description' => $description,
            'period' => $period->toArray(),
            'periodic' => $periodic,
            'summary' => $report['summary'] ?? [],
            'tables' => $report['tables'],
            'chart' => $report['chart'] ?? null,
            'notes' => $report['notes'] ?? [],
        ];
    }

    /**
     * Order figures added up per group of the period (empty groups included).
     *
     * @return array<string, array<string, int|string>>
     */
    public function periodTotals(ReportPeriod $period): array
    {
        $empty = ['orders' => 0, 'coupon_orders' => 0, 'units' => 0, 'returned' => 0, 'gross' => 0, 'list_price' => 0, 'product_discount' => 0, 'coupon_discount' => 0, 'refunded' => 0, 'net' => 0, 'net_refund' => 0, 'shipping' => 0, 'shipping_refund' => 0, 'tax' => 0, 'tax_refund' => 0, 'cost' => 0];
        $groups = [];

        foreach ($period->buckets() as $bucket => $label) {
            $groups[$bucket] = ['period' => $label, ...$empty];
        }

        $this->ledger->each($period->from, $period->to, function (array $order, array $lines) use (&$groups, $period, $empty): void {
            $bucket = $period->bucket($order['placed_at']);
            $groups[$bucket] ??= ['period' => $bucket, ...$empty];
            $group = &$groups[$bucket];
            $group['orders']++;
            $group['coupon_orders'] += $order['coupon_discount'] > 0 ? 1 : 0;
            $group['list_price'] += array_sum(array_column($lines, 'gross'));

            foreach (['units', 'returned', 'gross', 'product_discount', 'coupon_discount', 'refunded', 'net', 'net_refund', 'shipping', 'shipping_refund', 'tax', 'tax_refund', 'cost'] as $field) {
                $group[$field] += $order[$field];
            }
        });

        return $groups;
    }

    /**
     * Lines added up per product (or per variation).
     *
     * @return list<array<string, mixed>>
     */
    public function productTotals(ReportPeriod $period, bool $byVariation): array
    {
        $items = [];

        $this->ledger->each($period->from, $period->to, function (array $order, array $lines) use (&$items, $byVariation): void {
            foreach ($lines as $line) {
                if ($byVariation && $line['variation_id'] === null && $line['variation_label'] === null) {
                    continue;
                }

                $key = $byVariation
                    ? ($line['variation_id'] !== null ? 'v'.$line['variation_id'] : 'l'.$line['product_name'].'|'.$line['variation_label'])
                    : ($line['product_id'] !== null ? 'p'.$line['product_id'] : 'n'.$line['product_name']);

                $items[$key] ??= [
                    'product_id' => $line['product_id'],
                    'product' => $line['product_name'],
                    'variation' => $byVariation ? $line['variation_label'] : null,
                    'sku' => $byVariation || $line['variation_id'] === null ? $line['sku'] : null,
                    'orders' => [],
                    'quantity' => 0, 'returned' => 0, 'gross' => 0, 'product_discount' => 0, 'coupon_discount' => 0, 'net' => 0, 'refund' => 0, 'cost' => 0, 'missing_cost' => 0,
                ];
                $item = &$items[$key];
                $item['orders'][$order['id']] = true;

                foreach (['quantity', 'returned', 'gross', 'product_discount', 'coupon_discount', 'net', 'refund', 'cost'] as $field) {
                    $item[$field] += $line[$field];
                }

                $item['missing_cost'] += $line['has_cost'] ? 0 : 1;
                unset($item);
            }
        });

        return array_values(array_map(fn (array $item): array => [...$item, 'orders' => count($item['orders'])], $items));
    }

    /**
     * @return array<string, mixed>
     */
    private function sales(ReportPeriod $period): array
    {
        $groups = $this->periodTotals($period);
        $rows = array_map(fn (array $group): array => [
            'period' => $group['period'],
            'orders' => $group['orders'],
            'units' => $group['units'],
            'returned' => $group['returned'],
            'gross_sales' => $this->money($group['gross']),
            'discounts' => $this->money($group['product_discount'] + $group['coupon_discount']),
            'refunds' => $this->money($group['refunded']),
            'net_sales' => $this->money($group['net'] - $group['net_refund']),
            'average_order' => $this->money($group['orders'] > 0 ? intdiv($group['gross'], $group['orders']) : 0),
        ], array_values($groups));
        $sum = $this->sum($groups);

        return [
            'summary' => [
                ['label' => 'Orders', 'value' => $sum['orders'], 'type' => 'number'],
                ['label' => 'Gross sales', 'value' => $this->money($sum['gross']), 'type' => 'money'],
                ['label' => 'Net sales', 'value' => $this->money($sum['net'] - $sum['net_refund']), 'type' => 'money'],
                ['label' => 'Average order', 'value' => $this->money($sum['orders'] > 0 ? intdiv($sum['gross'], $sum['orders']) : 0), 'type' => 'money'],
            ],
            'tables' => [$this->table(null, [
                'period' => ['Period', 'text'],
                'orders' => ['Orders', 'number'],
                'units' => ['Units sold', 'number'],
                'returned' => ['Units returned', 'number'],
                'gross_sales' => ['Gross sales', 'money'],
                'discounts' => ['Discounts', 'money'],
                'refunds' => ['Refunds', 'money'],
                'net_sales' => ['Net sales', 'money'],
                'average_order' => ['Average order', 'money'],
            ], $rows, [
                'period' => 'Total',
                'orders' => $sum['orders'],
                'units' => $sum['units'],
                'returned' => $sum['returned'],
                'gross_sales' => $this->money($sum['gross']),
                'discounts' => $this->money($sum['product_discount'] + $sum['coupon_discount']),
                'refunds' => $this->money($sum['refunded']),
                'net_sales' => $this->money($sum['net'] - $sum['net_refund']),
                'average_order' => $this->money($sum['orders'] > 0 ? intdiv($sum['gross'], $sum['orders']) : 0),
            ])],
            'chart' => ['type' => 'bar', 'x' => 'period', 'series' => ['gross_sales', 'net_sales']],
            'notes' => [
                'Gross sales are order totals (with shipping and tax). Net sales are product revenue after discounts and refunds, without tax and shipping.',
                'Cancelled and failed orders are left out. Refunds count against the date the order was placed.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function revenue(ReportPeriod $period): array
    {
        $groups = $this->periodTotals($period);
        $row = fn (array $group, string $label): array => [
            'period' => $label,
            'gross_sales' => $this->money($group['gross']),
            'refunds' => $this->money($group['refunded']),
            'revenue' => $this->money($group['gross'] - $group['refunded']),
            'products' => $this->money($group['net'] - $group['net_refund']),
            'shipping' => $this->money($group['shipping'] - $group['shipping_refund']),
            'tax' => $this->money($group['tax'] - $group['tax_refund']),
            'cost' => $this->money($group['cost']),
            'profit' => $this->money($group['net'] - $group['net_refund'] - $group['cost']),
        ];
        $sum = $this->sum($groups);

        return [
            'summary' => [
                ['label' => 'Revenue', 'value' => $this->money($sum['gross'] - $sum['refunded']), 'type' => 'money'],
                ['label' => 'Product revenue', 'value' => $this->money($sum['net'] - $sum['net_refund']), 'type' => 'money'],
                ['label' => 'Tax collected', 'value' => $this->money($sum['tax'] - $sum['tax_refund']), 'type' => 'money'],
                ['label' => 'Profit', 'value' => $this->money($sum['net'] - $sum['net_refund'] - $sum['cost']), 'type' => 'money'],
            ],
            'tables' => [$this->table(null, [
                'period' => ['Period', 'text'],
                'gross_sales' => ['Gross sales', 'money'],
                'refunds' => ['Refunds', 'money'],
                'revenue' => ['Revenue', 'money'],
                'products' => ['Products', 'money'],
                'shipping' => ['Shipping', 'money'],
                'tax' => ['Tax', 'money'],
                'cost' => ['Product cost', 'money'],
                'profit' => ['Profit', 'money'],
            ], array_map(fn (array $group): array => $row($group, $group['period']), array_values($groups)), $row($sum, 'Total'))],
            'chart' => ['type' => 'line', 'x' => 'period', 'series' => ['revenue', 'products', 'profit']],
            'notes' => [
                'Revenue is gross sales minus refunds; it splits into product revenue, shipping and tax (all after refunds).',
                'Profit is product revenue minus the cost of the units sold (cost price recorded on each order). Shipping and tax are not part of profit.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orders(ReportPeriod $period): array
    {
        $base = Order::query()->whereBetween('placed_at', [$period->from, $period->to]);
        $byStatus = (clone $base)->toBase()
            ->selectRaw('status, COUNT(*) as orders, COALESCE(SUM(grand_total), 0) as value')
            ->groupBy('status')
            ->get()
            ->keyBy('status');
        $total = (int) $byStatus->sum('orders');
        $counted = array_map(fn (OrderStatus $status): string => $status->value, SalesLedger::statuses());

        $statusRows = [];

        foreach (OrderStatus::cases() as $status) {
            $row = $byStatus->get($status->value);
            $orders = (int) ($row->orders ?? 0);
            $statusRows[] = [
                'status' => $status->label(),
                'orders' => $orders,
                'share' => $this->percent($orders, $total),
                'value' => $this->money(Money::toMinor($row->value ?? 0)),
            ];
        }

        $methods = (clone $base)->whereIn('status', $counted)->toBase()
            ->selectRaw('payment_method, COUNT(*) as orders, COALESCE(SUM(grand_total), 0) as value, COALESCE(SUM(amount_paid), 0) as paid')
            ->groupBy('payment_method')
            ->orderByDesc('orders')
            ->get();
        $countedOrders = (int) $methods->sum('orders');
        $countedValue = Money::toMinor($methods->sum(fn (object $row): float => (float) $row->value));
        $cancelled = (int) ($byStatus->get(OrderStatus::Cancelled->value)->orders ?? 0) + (int) ($byStatus->get(OrderStatus::Failed->value)->orders ?? 0);
        $names = DB::table('payment_methods')->pluck('name', 'code');

        return [
            'summary' => [
                ['label' => 'Orders placed', 'value' => $total, 'type' => 'number'],
                ['label' => 'Counted as sales', 'value' => $countedOrders, 'type' => 'number'],
                ['label' => 'Average order', 'value' => $this->money($countedOrders > 0 ? intdiv($countedValue, $countedOrders) : 0), 'type' => 'money'],
                ['label' => 'Cancelled or failed', 'value' => $this->percent($cancelled, $total), 'type' => 'percent'],
            ],
            'tables' => [
                $this->table('By status', [
                    'status' => ['Status', 'text'],
                    'orders' => ['Orders', 'number'],
                    'share' => ['Share', 'percent'],
                    'value' => ['Order value', 'money'],
                ], $statusRows, ['status' => 'Total', 'orders' => $total, 'share' => $total > 0 ? 100.0 : 0.0, 'value' => $this->money(Money::toMinor($byStatus->sum(fn (object $row): float => (float) $row->value)))]),
                $this->table('By payment method', [
                    'method' => ['Payment method', 'text'],
                    'orders' => ['Orders', 'number'],
                    'share' => ['Share', 'percent'],
                    'value' => ['Order value', 'money'],
                    'paid' => ['Paid so far', 'money'],
                ], $methods->map(fn (object $row): array => [
                    'method' => (string) ($names[$row->payment_method] ?? $row->payment_method),
                    'orders' => (int) $row->orders,
                    'share' => $this->percent((int) $row->orders, $countedOrders),
                    'value' => $this->money(Money::toMinor($row->value)),
                    'paid' => $this->money(Money::toMinor($row->paid)),
                ])->all(), null),
            ],
            'notes' => ['Payment methods cover orders that count as sales (not cancelled or failed).'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function discounts(ReportPeriod $period): array
    {
        $groups = $this->periodTotals($period);
        $row = fn (array $group, string $label): array => [
            'period' => $label,
            'orders' => $group['orders'],
            'coupon_orders' => $group['coupon_orders'],
            'product_discounts' => $this->money($group['product_discount']),
            'coupon_discounts' => $this->money($group['coupon_discount']),
            'total' => $this->money($group['product_discount'] + $group['coupon_discount']),
            'rate' => $this->percent($group['product_discount'] + $group['coupon_discount'], $group['list_price']),
        ];
        $sum = $this->sum($groups);

        return [
            'summary' => [
                ['label' => 'Total discounts', 'value' => $this->money($sum['product_discount'] + $sum['coupon_discount']), 'type' => 'money'],
                ['label' => 'Sale prices', 'value' => $this->money($sum['product_discount']), 'type' => 'money'],
                ['label' => 'Coupons', 'value' => $this->money($sum['coupon_discount']), 'type' => 'money'],
                ['label' => 'Of list prices', 'value' => $this->percent($sum['product_discount'] + $sum['coupon_discount'], $sum['list_price']), 'type' => 'percent'],
            ],
            'tables' => [$this->table(null, [
                'period' => ['Period', 'text'],
                'orders' => ['Orders', 'number'],
                'coupon_orders' => ['With coupon', 'number'],
                'product_discounts' => ['Sale price discounts', 'money'],
                'coupon_discounts' => ['Coupon discounts', 'money'],
                'total' => ['Total discounts', 'money'],
                'rate' => ['Of list prices', 'percent'],
            ], array_map(fn (array $group): array => $row($group, $group['period']), array_values($groups)), $row($sum, 'Total'))],
            'chart' => ['type' => 'bar', 'x' => 'period', 'series' => ['product_discounts', 'coupon_discounts']],
            'notes' => ['"Of list prices" compares the discounts with what the items would have cost at their regular prices.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function coupons(ReportPeriod $period): array
    {
        $rows = DB::table('coupon_usages')
            ->join('orders', 'orders.id', '=', 'coupon_usages.order_id')
            ->leftJoin('coupons', 'coupons.id', '=', 'coupon_usages.coupon_id')
            ->whereBetween('orders.placed_at', [$period->from, $period->to])
            ->whereIn('orders.status', array_map(fn (OrderStatus $status): string => $status->value, SalesLedger::statuses()))
            ->groupBy('coupon_usages.coupon_id', 'coupons.code', 'coupons.type', 'coupons.is_active')
            ->selectRaw('coupons.code, coupons.type, coupons.is_active, COUNT(*) as uses, COUNT(DISTINCT COALESCE(orders.user_id, orders.customer_email)) as customers')
            ->selectRaw('COALESCE(SUM(coupon_usages.discount), 0) as discount, COALESCE(SUM(orders.grand_total), 0) as sales, MAX(orders.placed_at) as last_used')
            ->orderByDesc('uses')
            ->get()
            ->map(fn (object $row): array => [
                'code' => (string) ($row->code ?? 'Deleted coupon'),
                'type' => str_replace('_', ' ', (string) $row->type),
                'uses' => (int) $row->uses,
                'customers' => (int) $row->customers,
                'discount' => $this->money(Money::toMinor($row->discount)),
                'average_discount' => $this->money((int) round(Money::toMinor($row->discount) / max(1, (int) $row->uses))),
                'sales' => $this->money(Money::toMinor($row->sales)),
                'last_used' => $row->last_used !== null ? substr((string) $row->last_used, 0, 10) : null,
            ])
            ->all();

        $uses = array_sum(array_column($rows, 'uses'));
        $discount = array_sum(array_map(fn (array $row): int => Money::toMinor($row['discount']), $rows));
        $sales = array_sum(array_map(fn (array $row): int => Money::toMinor($row['sales']), $rows));

        return [
            'summary' => [
                ['label' => 'Coupons used', 'value' => count($rows), 'type' => 'number'],
                ['label' => 'Orders with a coupon', 'value' => $uses, 'type' => 'number'],
                ['label' => 'Discount given', 'value' => $this->money($discount), 'type' => 'money'],
                ['label' => 'Sales with coupons', 'value' => $this->money($sales), 'type' => 'money'],
            ],
            'tables' => [$this->table(null, [
                'code' => ['Coupon', 'text'],
                'type' => ['Type', 'text'],
                'uses' => ['Uses', 'number'],
                'customers' => ['Customers', 'number'],
                'discount' => ['Discount given', 'money'],
                'average_discount' => ['Average discount', 'money'],
                'sales' => ['Order value', 'money'],
                'last_used' => ['Last used', 'date'],
            ], $rows, ['code' => 'Total', 'type' => null, 'uses' => $uses, 'customers' => null, 'discount' => $this->money($discount), 'average_discount' => $this->money((int) round($discount / max(1, $uses))), 'sales' => $this->money($sales), 'last_used' => null])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function taxReport(ReportPeriod $period): array
    {
        $report = $this->tax->report($period->from, $period->to);

        return [
            'summary' => [
                ['label' => 'Orders', 'value' => $report['orders'], 'type' => 'number'],
                ['label' => 'Tax on items', 'value' => $report['items_tax'], 'type' => 'money'],
                ['label' => 'Tax on shipping', 'value' => $report['shipping_tax'], 'type' => 'money'],
                ['label' => 'Total tax', 'value' => $report['tax_total'], 'type' => 'money'],
            ],
            'tables' => [
                $this->table('By rate (items)', [
                    'label' => ['Tax', 'text'],
                    'rate' => ['Rate', 'percent'],
                    'orders' => ['Orders', 'number'],
                    'taxable' => ['Taxable amount', 'money'],
                    'tax' => ['Tax', 'money'],
                ], array_map(fn (array $rate): array => [...$rate, 'rate' => round((float) $rate['rate'], 2)], $report['rates']), null),
                $this->table('By day', [
                    'date' => ['Date', 'date'],
                    'orders' => ['Orders', 'number'],
                    'tax' => ['Tax', 'money'],
                ], $report['days'], ['date' => 'Total', 'orders' => $report['orders'], 'tax' => $report['tax_total']]),
            ],
            'notes' => ['Tax at the rates recorded on each order. Cancelled, failed and refunded orders are left out.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function products(ReportPeriod $period, bool $byVariation): array
    {
        $items = $this->productTotals($period, $byVariation);
        usort($items, fn (array $a, array $b): int => ($b['net'] - $b['refund']) <=> ($a['net'] - $a['refund']));
        $revenue = array_sum(array_map(fn (array $item): int => $item['net'] - $item['refund'], $items));

        $rows = array_map(fn (array $item): array => [
            'product' => $item['product'],
            ...($byVariation ? ['variation' => $item['variation']] : []),
            'sku' => $item['sku'],
            'orders' => $item['orders'],
            'units' => $item['quantity'],
            'returned' => $item['returned'],
            'gross_sales' => $this->money($item['gross']),
            'discounts' => $this->money($item['product_discount'] + $item['coupon_discount']),
            'net_revenue' => $this->money($item['net'] - $item['refund']),
            'share' => $this->percent($item['net'] - $item['refund'], $revenue),
        ], $items);

        $columns = [
            'product' => ['Product', 'text'],
            ...($byVariation ? ['variation' => ['Variation', 'text']] : []),
            'sku' => ['SKU', 'text'],
            'orders' => ['Orders', 'number'],
            'units' => ['Units sold', 'number'],
            'returned' => ['Returned', 'number'],
            'gross_sales' => ['Sales at list price', 'money'],
            'discounts' => ['Discounts', 'money'],
            'net_revenue' => ['Net revenue', 'money'],
            'share' => ['Share', 'percent'],
        ];

        return [
            'summary' => [
                ['label' => $byVariation ? 'Variations sold' : 'Products sold', 'value' => count($items), 'type' => 'number'],
                ['label' => 'Units sold', 'value' => array_sum(array_column($items, 'quantity')), 'type' => 'number'],
                ['label' => 'Units returned', 'value' => array_sum(array_column($items, 'returned')), 'type' => 'number'],
                ['label' => 'Net revenue', 'value' => $this->money($revenue), 'type' => 'money'],
            ],
            'tables' => [$this->table(null, $columns, $rows, [
                'product' => 'Total',
                ...($byVariation ? ['variation' => null] : []),
                'sku' => null,
                'orders' => null,
                'units' => array_sum(array_column($items, 'quantity')),
                'returned' => array_sum(array_column($items, 'returned')),
                'gross_sales' => $this->money(array_sum(array_column($items, 'gross'))),
                'discounts' => $this->money(array_sum(array_column($items, 'product_discount')) + array_sum(array_column($items, 'coupon_discount'))),
                'net_revenue' => $this->money($revenue),
                'share' => $revenue !== 0 ? 100.0 : 0.0,
            ])],
            'notes' => ['Net revenue is after discounts and refunds, without tax. Products deleted since are listed under the name they were sold with.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bestSellers(ReportPeriod $period): array
    {
        $items = $this->productTotals($period, false);
        usort($items, fn (array $a, array $b): int => [$b['quantity'] - $b['returned'], $b['net'] - $b['refund']] <=> [$a['quantity'] - $a['returned'], $a['net'] - $a['refund']]);
        $items = array_slice(array_values(array_filter($items, fn (array $item): bool => $item['quantity'] - $item['returned'] > 0)), 0, 50);

        return [
            'tables' => [$this->table(null, [
                'rank' => ['#', 'number'],
                'product' => ['Product', 'text'],
                'sku' => ['SKU', 'text'],
                'units' => ['Units sold', 'number'],
                'orders' => ['Orders', 'number'],
                'net_revenue' => ['Net revenue', 'money'],
            ], array_map(fn (array $item, int $index): array => [
                'rank' => $index + 1,
                'product' => $item['product'],
                'sku' => $item['sku'],
                'units' => $item['quantity'] - $item['returned'],
                'orders' => $item['orders'],
                'net_revenue' => $this->money($item['net'] - $item['refund']),
            ], $items, array_keys($items)), null)],
            'chart' => ['type' => 'hbar', 'x' => 'product', 'series' => ['units']],
            'notes' => ['Units sold are after returns.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profit(ReportPeriod $period, bool $byVariation): array
    {
        $items = $this->productTotals($period, $byVariation);
        usort($items, fn (array $a, array $b): int => ($b['net'] - $b['refund'] - $b['cost']) <=> ($a['net'] - $a['refund'] - $a['cost']));

        $rows = array_map(function (array $item) use ($byVariation): array {
            $revenue = $item['net'] - $item['refund'];

            return [
                'product' => $item['product'],
                ...($byVariation ? ['variation' => $item['variation']] : []),
                'sku' => $item['sku'],
                'units' => $item['quantity'] - $item['returned'],
                'net_revenue' => $this->money($revenue),
                'cost' => $this->money($item['cost']),
                'profit' => $this->money($revenue - $item['cost']),
                'margin' => $this->percent($revenue - $item['cost'], $revenue),
                'cost_missing' => $item['missing_cost'] > 0 ? 'Yes' : '',
            ];
        }, $items);

        $revenue = array_sum(array_map(fn (array $item): int => $item['net'] - $item['refund'], $items));
        $cost = array_sum(array_column($items, 'cost'));
        $missing = count(array_filter($items, fn (array $item): bool => $item['missing_cost'] > 0));

        return [
            'summary' => [
                ['label' => 'Net revenue', 'value' => $this->money($revenue), 'type' => 'money'],
                ['label' => 'Cost of goods', 'value' => $this->money($cost), 'type' => 'money'],
                ['label' => 'Profit', 'value' => $this->money($revenue - $cost), 'type' => 'money'],
                ['label' => 'Margin', 'value' => $this->percent($revenue - $cost, $revenue), 'type' => 'percent'],
            ],
            'tables' => [$this->table(null, [
                'product' => ['Product', 'text'],
                ...($byVariation ? ['variation' => ['Variation', 'text']] : []),
                'sku' => ['SKU', 'text'],
                'units' => ['Units sold', 'number'],
                'net_revenue' => ['Net revenue', 'money'],
                'cost' => ['Cost', 'money'],
                'profit' => ['Profit', 'money'],
                'margin' => ['Margin', 'percent'],
                'cost_missing' => ['No cost price', 'text'],
            ], $rows, [
                'product' => 'Total',
                ...($byVariation ? ['variation' => null] : []),
                'sku' => null,
                'units' => array_sum(array_column($rows, 'units')),
                'net_revenue' => $this->money($revenue),
                'cost' => $this->money($cost),
                'profit' => $this->money($revenue - $cost),
                'margin' => $this->percent($revenue - $cost, $revenue),
                'cost_missing' => $missing > 0 ? (string) $missing : '',
            ])],
            'notes' => array_values(array_filter([
                'Profit = net revenue (after discounts and refunds, without tax and shipping) − cost of the units kept by customers, at the cost price recorded when each order was placed. Units returned to stock cost nothing.',
                $missing > 0 ? "{$missing} ".($missing === 1 ? 'item was' : 'items were').' sold without a cost price, so their profit is overstated. Add cost prices to the products for future orders.' : null,
            ])),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function customers(ReportPeriod $period): array
    {
        $customers = [];

        $this->ledger->each($period->from, $period->to, function (array $order) use (&$customers): void {
            $key = $order['user_id'] !== null ? 'u'.$order['user_id'] : 'g'.$order['customer_email'];
            $customers[$key] ??= [
                'name' => $order['customer_name'],
                'email' => $order['customer_email'],
                'type' => $order['user_id'] !== null ? 'Registered' : 'Guest',
                'orders' => 0, 'units' => 0, 'gross' => 0, 'refunded' => 0,
                'first_order' => $order['placed_at'], 'last_order' => $order['placed_at'],
            ];
            $customer = &$customers[$key];
            $customer['orders']++;
            $customer['units'] += $order['units'] - $order['returned'];
            $customer['gross'] += $order['gross'];
            $customer['refunded'] += $order['refunded'];
            $customer['first_order'] = $order['placed_at']->lt($customer['first_order']) ? $order['placed_at'] : $customer['first_order'];

            if ($order['placed_at']->gte($customer['last_order'])) {
                $customer['last_order'] = $order['placed_at'];
                $customer['name'] = $order['customer_name'];
            }
        });

        usort($customers, fn (array $a, array $b): int => ($b['gross'] - $b['refunded']) <=> ($a['gross'] - $a['refunded']));
        $spent = array_sum(array_map(fn (array $customer): int => $customer['gross'] - $customer['refunded'], $customers));
        $orders = array_sum(array_column($customers, 'orders'));
        $newAccounts = User::query()->whereBetween('created_at', [$period->from, $period->to])->count();
        $returning = count(array_filter($customers, fn (array $customer): bool => $customer['orders'] > 1));

        return [
            'summary' => [
                ['label' => 'Customers who ordered', 'value' => count($customers), 'type' => 'number'],
                ['label' => 'Ordered more than once', 'value' => $returning, 'type' => 'number'],
                ['label' => 'New accounts', 'value' => $newAccounts, 'type' => 'number'],
                ['label' => 'Average spend', 'value' => $this->money(count($customers) > 0 ? intdiv($spent, count($customers)) : 0), 'type' => 'money'],
            ],
            'tables' => [$this->table(null, [
                'name' => ['Customer', 'text'],
                'email' => ['Email', 'text'],
                'type' => ['Account', 'text'],
                'orders' => ['Orders', 'number'],
                'units' => ['Units', 'number'],
                'spent' => ['Spent', 'money'],
                'average_order' => ['Average order', 'money'],
                'first_order' => ['First order', 'date'],
                'last_order' => ['Last order', 'date'],
            ], array_map(fn (array $customer): array => [
                'name' => $customer['name'],
                'email' => $customer['email'],
                'type' => $customer['type'],
                'orders' => $customer['orders'],
                'units' => $customer['units'],
                'spent' => $this->money($customer['gross'] - $customer['refunded']),
                'average_order' => $this->money(intdiv($customer['gross'], max(1, $customer['orders']))),
                'first_order' => $customer['first_order']->toDateString(),
                'last_order' => $customer['last_order']->toDateString(),
            ], $customers), [
                'name' => 'Total', 'email' => null, 'type' => null, 'orders' => $orders,
                'units' => array_sum(array_column($customers, 'units')),
                'spent' => $this->money($spent), 'average_order' => null, 'first_order' => null, 'last_order' => null,
            ])],
            'notes' => ['Spent is the order totals minus refunds, for orders placed in the period. Guests are grouped by email address.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payments(ReportPeriod $period): array
    {
        $rows = DB::table('payments')
            ->where('status', PaymentTransactionStatus::Completed->value)
            ->whereBetween(DB::raw('COALESCE(processed_at, created_at)'), [$period->from, $period->to])
            ->groupBy('method_name')
            ->selectRaw('method_name, SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as payments, SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as refunds', [PaymentTransactionType::Payment->value, PaymentTransactionType::Refund->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN type = ? THEN amount ELSE 0 END), 0) as received, COALESCE(SUM(CASE WHEN type = ? THEN amount ELSE 0 END), 0) as refunded', [PaymentTransactionType::Payment->value, PaymentTransactionType::Refund->value])
            ->orderByDesc('received')
            ->get()
            ->map(fn (object $row): array => [
                'method' => (string) $row->method_name,
                'payments' => (int) $row->payments,
                'received' => $this->money(Money::toMinor($row->received)),
                'refunds' => (int) $row->refunds,
                'refunded' => $this->money(Money::toMinor($row->refunded)),
                'net' => $this->money(Money::toMinor($row->received) - Money::toMinor($row->refunded)),
            ])
            ->all();

        $received = array_sum(array_map(fn (array $row): int => Money::toMinor($row['received']), $rows));
        $refunded = array_sum(array_map(fn (array $row): int => Money::toMinor($row['refunded']), $rows));
        $pending = DB::table('payments')
            ->where('status', PaymentTransactionStatus::Pending->value)
            ->where('type', PaymentTransactionType::Payment->value)
            ->whereBetween('created_at', [$period->from, $period->to])
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(amount), 0) as amount')
            ->first();

        return [
            'summary' => [
                ['label' => 'Received', 'value' => $this->money($received), 'type' => 'money'],
                ['label' => 'Refunded', 'value' => $this->money($refunded), 'type' => 'money'],
                ['label' => 'Net received', 'value' => $this->money($received - $refunded), 'type' => 'money'],
                ['label' => 'Awaiting confirmation', 'value' => $this->money(Money::toMinor($pending->amount ?? 0)), 'type' => 'money'],
            ],
            'tables' => [$this->table(null, [
                'method' => ['Payment method', 'text'],
                'payments' => ['Payments', 'number'],
                'received' => ['Received', 'money'],
                'refunds' => ['Refunds', 'number'],
                'refunded' => ['Refunded', 'money'],
                'net' => ['Net', 'money'],
            ], $rows, [
                'method' => 'Total',
                'payments' => array_sum(array_column($rows, 'payments')),
                'received' => $this->money($received),
                'refunds' => array_sum(array_column($rows, 'refunds')),
                'refunded' => $this->money($refunded),
                'net' => $this->money($received - $refunded),
            ])],
            'notes' => ['Completed transactions by the date they were processed, whenever the order was placed. "Awaiting confirmation" are customer-reported transfers not confirmed yet.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function refunds(ReportPeriod $period): array
    {
        $rows = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->leftJoin('return_requests', 'return_requests.payment_id', '=', 'payments.id')
            ->leftJoin('admins', 'admins.id', '=', 'payments.admin_id')
            ->where('payments.type', PaymentTransactionType::Refund->value)
            ->where('payments.status', PaymentTransactionStatus::Completed->value)
            ->whereBetween(DB::raw('COALESCE(payments.processed_at, payments.created_at)'), [$period->from, $period->to])
            ->orderByDesc(DB::raw('COALESCE(payments.processed_at, payments.created_at)'))
            ->selectRaw('COALESCE(payments.processed_at, payments.created_at) as refunded_at, orders.order_number, orders.customer_name, payments.method_name, payments.amount, payments.transaction_id, return_requests.return_number, admins.name as admin_name, payments.note')
            ->get()
            ->map(fn (object $row): array => [
                'date' => substr((string) $row->refunded_at, 0, 10),
                'order' => (string) $row->order_number,
                'customer' => (string) $row->customer_name,
                'method' => (string) $row->method_name,
                'amount' => $this->money(Money::toMinor($row->amount)),
                'return' => $row->return_number,
                'reference' => $row->transaction_id,
                'by' => $row->admin_name,
                'note' => $row->note,
            ])
            ->all();

        $total = array_sum(array_map(fn (array $row): int => Money::toMinor($row['amount']), $rows));
        $withReturn = count(array_filter($rows, fn (array $row): bool => $row['return'] !== null));

        return [
            'summary' => [
                ['label' => 'Refunds', 'value' => count($rows), 'type' => 'number'],
                ['label' => 'Amount refunded', 'value' => $this->money($total), 'type' => 'money'],
                ['label' => 'For returns', 'value' => $withReturn, 'type' => 'number'],
                ['label' => 'Average refund', 'value' => $this->money(count($rows) > 0 ? intdiv($total, count($rows)) : 0), 'type' => 'money'],
            ],
            'tables' => [$this->table(null, [
                'date' => ['Date', 'date'],
                'order' => ['Order', 'text'],
                'customer' => ['Customer', 'text'],
                'method' => ['Method', 'text'],
                'amount' => ['Amount', 'money'],
                'return' => ['Return', 'text'],
                'reference' => ['Reference', 'text'],
                'by' => ['By', 'text'],
                'note' => ['Note', 'text'],
            ], $rows, ['date' => 'Total', 'order' => null, 'customer' => null, 'method' => null, 'amount' => $this->money($total), 'return' => null, 'reference' => null, 'by' => null, 'note' => null])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inventoryReport(ReportPeriod $period): array
    {
        $report = $this->inventory->report(Carbon::instance($period->from), Carbon::instance($period->to));
        $summary = $this->inventory->summary();

        return [
            'summary' => [
                ['label' => 'Units in stock', 'value' => $summary['units'], 'type' => 'number'],
                ['label' => 'Stock value (cost)', 'value' => $summary['cost_value'], 'type' => 'money'],
                ['label' => 'Stock value (retail)', 'value' => $summary['retail_value'], 'type' => 'money'],
                ['label' => 'Low / out of stock', 'value' => "{$summary['low_stock']} / {$summary['out_of_stock']}", 'type' => 'text'],
            ],
            'tables' => [
                $this->table('Stock by warehouse (now)', [
                    'name' => ['Warehouse', 'text'],
                    'code' => ['Code', 'text'],
                    'items' => ['Items in stock', 'number'],
                    'units' => ['Units', 'number'],
                    'cost_value' => ['Value at cost', 'money'],
                    'retail_value' => ['Value at selling price', 'money'],
                ], array_map(fn (array $warehouse): array => [
                    'name' => $warehouse['name'].($warehouse['is_default'] ? ' (default)' : ''),
                    'code' => $warehouse['code'],
                    'items' => $warehouse['items'],
                    'units' => $warehouse['units'],
                    'cost_value' => $warehouse['cost_value'],
                    'retail_value' => $warehouse['retail_value'],
                ], $report['warehouses']), [
                    'name' => 'Total', 'code' => null,
                    'items' => null,
                    'units' => array_sum(array_column($report['warehouses'], 'units')),
                    'cost_value' => $this->money(array_sum(array_map(fn (array $warehouse): int => Money::toMinor($warehouse['cost_value']), $report['warehouses']))),
                    'retail_value' => $this->money(array_sum(array_map(fn (array $warehouse): int => Money::toMinor($warehouse['retail_value']), $report['warehouses']))),
                ]),
                $this->table('Stock movements in the period', [
                    'label' => ['Movement', 'text'],
                    'entries' => ['Entries', 'number'],
                    'units' => ['Units (+ in / − out)', 'number'],
                ], array_map(fn (array $movement): array => ['label' => $movement['label'], 'entries' => $movement['entries'], 'units' => $movement['units']], $report['movements']), null),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lowStock(): array
    {
        $items = $this->inventory->stockLevels(['stock' => 'alerts'], 5000)->items();
        $out = count(array_filter($items, fn (array $item): bool => $item['stock_state'] === 'out'));

        return [
            'summary' => [
                ['label' => 'Out of stock', 'value' => $out, 'type' => 'number'],
                ['label' => 'Low stock', 'value' => count($items) - $out, 'type' => 'number'],
            ],
            'tables' => [$this->table(null, [
                'product' => ['Product', 'text'],
                'variation' => ['Variation', 'text'],
                'sku' => ['SKU', 'text'],
                'stock' => ['In stock', 'number'],
                'alert_at' => ['Alert at', 'number'],
                'state' => ['State', 'text'],
                'cost_price' => ['Cost price', 'money'],
                'price' => ['Selling price', 'money'],
            ], array_map(fn (array $item): array => [
                'product' => $item['product_name'],
                'variation' => $item['variation_label'],
                'sku' => $item['sku'],
                'stock' => $item['quantity'],
                'alert_at' => $item['low_stock_threshold'],
                'state' => $item['stock_state'] === 'out' ? 'Out of stock' : 'Low stock',
                'cost_price' => $item['cost_price'],
                'price' => $item['price'],
            ], $items), null)],
            'notes' => ['Stock now (all warehouses), whatever dates are chosen.'],
        ];
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $columns  key => [label, type]
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>|null  $totals
     * @return array<string, mixed> Table
     */
    private function table(?string $title, array $columns, array $rows, ?array $totals): array
    {
        return [
            'title' => $title,
            'columns' => array_map(fn (string $key, array $column): array => ['key' => $key, 'label' => $column[0], 'type' => $column[1]], array_keys($columns), $columns),
            'rows' => array_values($rows),
            'totals' => $totals,
        ];
    }

    /**
     * Totals of all period groups.
     *
     * @param  array<string, array<string, int|string>>  $groups
     * @return array<string, int>
     */
    private function sum(array $groups): array
    {
        $sum = [];

        foreach ($groups as $group) {
            foreach ($group as $field => $value) {
                if (is_int($value)) {
                    $sum[$field] = ($sum[$field] ?? 0) + $value;
                }
            }
        }

        return $sum + ['orders' => 0, 'coupon_orders' => 0, 'units' => 0, 'returned' => 0, 'gross' => 0, 'list_price' => 0, 'product_discount' => 0, 'coupon_discount' => 0, 'refunded' => 0, 'net' => 0, 'net_refund' => 0, 'shipping' => 0, 'shipping_refund' => 0, 'tax' => 0, 'tax_refund' => 0, 'cost' => 0];
    }

    private function money(int $minor): string
    {
        return Money::fromMinor($minor);
    }

    private function percent(int $part, int $whole): float
    {
        return $whole !== 0 ? round($part * 100 / $whole, 1) : 0.0;
    }
}
