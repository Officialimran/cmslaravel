<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DateRangeFilter, { type RangeFilters } from '@admin/components/charts/DateRangeFilter.vue';
import TrendChart from '@admin/components/charts/TrendChart.vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import type { IconName } from '@admin/components/ui/icons';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDate, formatMoney } from '@admin/lib/format';
import { orderStatusColor } from '@admin/lib/orders';
import type { DashboardProductRow, EcommerceDashboard, ReportPeriodFilters } from '@admin/types';

const props = defineProps<{ summary: EcommerceDashboard; filters: ReportPeriodFilters; currency: string }>();

const { can } = usePermissions();
const loading = ref(false);

const money = (value: string | number): string => formatMoney(value, props.currency);
const compactMoney = (value: number): string => {
    if (Math.abs(value) < 10_000) {
        return money(value).replace(/[.,]00$/, '');
    }

    return new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: 1 }).format(value);
};

function apply(filters: RangeFilters): void {
    router.get('/admin/ecommerce', { ...filters }, {
        preserveState: true,
        preserveScroll: true,
        only: ['summary', 'filters'],
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

/** Change against the same length of time just before the period, in percent (null when there was nothing before). */
function change(current: string | number, previous: string | number): number | null {
    const before = Number(previous);

    return before === 0 ? null : Math.round(((Number(current) - before) / Math.abs(before)) * 1000) / 10;
}

interface HeadlineTile {
    label: string;
    value: string;
    change: number | null;
    detail: string;
}

const headline = computed<HeadlineTile[]>(() => {
    const { stats, previous } = props.summary;

    return [
        { label: 'Total revenue', value: money(stats.revenue), change: change(stats.revenue, previous.revenue), detail: `after ${money(stats.refunds)} in refunds` },
        { label: 'Total sales', value: money(stats.sales), change: change(stats.sales, previous.sales), detail: `${stats.units.toLocaleString()} units · avg ${money(stats.average_order)}` },
        { label: 'Orders', value: stats.orders.toLocaleString(), change: change(stats.sales_orders, previous.orders), detail: `${stats.sales_orders} counted as sales` },
        { label: 'Profit', value: money(stats.profit), change: change(stats.profit, previous.profit), detail: `${props.summary.profit.margin}% margin on products` },
        { label: 'Discounts given', value: money(stats.discounts), change: change(stats.discounts, previous.discounts), detail: `${props.summary.discounts.rate}% of list prices` },
    ];
});

interface CountTile {
    label: string;
    value: number;
    icon: IconName;
    href: string | null;
    tone: string;
    detail?: string;
}

const counts = computed<CountTile[]>(() => {
    const { stats } = props.summary;
    const orders = can('orders.view');
    const inventory = can('inventory.view');

    return [
        { label: 'Pending orders', value: stats.pending_orders, icon: 'clock', href: orders ? '/admin/orders?status=pending' : null, tone: 'text-amber-600' },
        { label: 'Processing', value: stats.processing_orders, icon: 'truck', href: orders ? '/admin/orders?status=processing' : null, tone: 'text-sky-600', detail: 'confirmed, on hold or shipped' },
        { label: 'Completed', value: stats.completed_orders, icon: 'check', href: orders ? '/admin/orders?status=delivered' : null, tone: 'text-emerald-600', detail: 'delivered' },
        { label: 'Cancelled', value: stats.cancelled_orders, icon: 'x', href: orders ? '/admin/orders?status=cancelled' : null, tone: 'text-rose-600', detail: `incl. failed · ${stats.refunded_orders} refunded` },
        { label: 'Products', value: stats.products, icon: 'cube', href: can('products.view') ? '/admin/products' : null, tone: 'text-slate-700' },
        { label: 'Customers', value: stats.customers, icon: 'users', href: can('customers.view') ? '/admin/customers' : null, tone: 'text-slate-700', detail: `${stats.new_customers} new in period` },
        { label: 'Low stock', value: stats.low_stock, icon: 'alert', href: inventory ? '/admin/inventory?stock=low' : null, tone: 'text-amber-600' },
        { label: 'Out of stock', value: stats.out_of_stock, icon: 'archive', href: inventory ? '/admin/inventory?stock=out' : null, tone: 'text-rose-600' },
    ];
});

const labels = computed(() => props.summary.series.map((row) => row.label));
const salesSeries = computed(() => [
    { label: 'Revenue', values: props.summary.series.map((row) => Number(row.revenue)) },
    { label: 'Profit', values: props.summary.series.map((row) => Number(row.profit)) },
]);
const ordersSeries = computed(() => [{ label: 'Orders', values: props.summary.series.map((row) => row.orders) }]);
const discountSeries = computed(() => [
    { label: 'Sale prices', values: props.summary.series.map((row) => Number(row.product_discounts)) },
    { label: 'Coupons', values: props.summary.series.map((row) => Number(row.coupon_discounts)) },
]);
const monthlySeries = computed(() => [
    { label: 'Sales', values: props.summary.monthly.map((row) => Number(row.sales)) },
    { label: 'Revenue', values: props.summary.monthly.map((row) => Number(row.revenue)) },
]);
const yearlySeries = computed(() => [{ label: 'Revenue', values: props.summary.yearly.map((row) => Number(row.revenue)) }]);

const share = (rows: DashboardProductRow[], value: (row: DashboardProductRow) => number, row: DashboardProductRow): string => {
    const max = Math.max(...rows.map(value), 1);

    return `${Math.max(2, (value(row) / max) * 100)}%`;
};

const warehouseMax = computed(() => Math.max(1, ...(props.summary.inventory?.warehouses.map((warehouse) => warehouse.units) ?? [])));
const reportLink = (key: string): string => `/admin/reports/${key}?from=${props.filters.from}&to=${props.filters.to}&group=${props.filters.group}`;
</script>

<template>
    <Head title="Store dashboard" />
    <PageHeader title="Store dashboard" description="Sales, revenue, profit, orders and stock, calculated from your orders and inventory.">
        <template v-if="can('reports.view')" #actions>
            <Link href="/admin/reports" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                <AppIcon name="chart" class="size-4" />
                All reports
            </Link>
        </template>
    </PageHeader>

    <DateRangeFilter :filters="filters" :loading="loading" class="mb-6" @apply="apply" />

    <div class="space-y-6" :class="{ 'opacity-60 transition-opacity': loading }">
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5" aria-label="Headline figures">
            <div v-for="tile in headline" :key="tile.label" class="card p-5">
                <p class="text-sm font-medium text-slate-500">{{ tile.label }}</p>
                <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ tile.value }}</p>
                <p class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-slate-500">
                    <span
                        v-if="tile.change !== null"
                        class="inline-flex items-center gap-0.5 font-medium"
                        :class="tile.change >= 0 ? 'text-emerald-700' : 'text-rose-700'"
                        title="Compared with the same length of time just before"
                    >
                        <AppIcon :name="tile.change >= 0 ? 'arrowUp' : 'arrowDown'" class="size-3" />
                        {{ Math.abs(tile.change) }}%
                    </span>
                    <span>{{ tile.detail }}</span>
                </p>
            </div>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="Orders, catalog and stock">
            <component
                :is="tile.href ? Link : 'div'"
                v-for="tile in counts"
                :key="tile.label"
                :href="tile.href ?? undefined"
                class="card flex items-center gap-3 p-4"
                :class="{ 'transition hover:border-indigo-200 hover:shadow-md': tile.href }"
            >
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-slate-50" :class="tile.tone"><AppIcon :name="tile.icon" class="size-5" /></span>
                <span class="min-w-0">
                    <span class="block text-xs font-medium text-slate-500">{{ tile.label }}</span>
                    <span class="block text-lg font-semibold text-slate-900 tabular-nums">{{ tile.value.toLocaleString() }}</span>
                    <span v-if="tile.detail" class="block truncate text-[11px] text-slate-400">{{ tile.detail }}</span>
                </span>
            </component>
        </section>

        <section class="grid gap-6 xl:grid-cols-3">
            <div class="card p-5 xl:col-span-2">
                <div class="mb-3 flex items-center justify-between">
                    <div>
                        <h2 class="font-semibold text-slate-900">Sales performance</h2>
                        <p class="text-xs text-slate-500">Revenue (after refunds) and product profit, {{ filters.group === 'day' ? 'per day' : `per ${filters.group}` }}</p>
                    </div>
                    <Link v-if="can('reports.view')" :href="reportLink('revenue')" class="text-sm text-indigo-600 hover:text-indigo-500">Revenue report</Link>
                </div>
                <TrendChart :labels="labels" :series="salesSeries" :format="money" :axis-format="compactMoney" />
            </div>
            <div class="card p-5">
                <div class="mb-3">
                    <h2 class="font-semibold text-slate-900">Orders</h2>
                    <p class="text-xs text-slate-500">Orders counted as sales</p>
                </div>
                <TrendChart type="bar" :labels="labels" :series="ordersSeries" :height="244" />
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-3">
            <div class="card p-5 xl:col-span-2">
                <div class="mb-3">
                    <h2 class="font-semibold text-slate-900">Monthly sales</h2>
                    <p class="text-xs text-slate-500">The 12 months up to {{ formatDate(filters.to) }}: order totals and what was kept after refunds</p>
                </div>
                <TrendChart type="bar" :labels="summary.monthly.map((row) => row.label)" :series="monthlySeries" :format="money" :axis-format="compactMoney" />
            </div>
            <div class="card p-5">
                <div class="mb-3">
                    <h2 class="font-semibold text-slate-900">Yearly revenue</h2>
                    <p class="text-xs text-slate-500">Revenue after refunds, last five years</p>
                </div>
                <TrendChart type="bar" :labels="summary.yearly.map((row) => row.label)" :series="yearlySeries" :format="money" :axis-format="compactMoney" :height="244" />
            </div>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="card p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="font-semibold text-slate-900">Profit</h2>
                    <Link v-if="can('reports.view')" :href="reportLink('product-profit')" class="text-sm text-indigo-600 hover:text-indigo-500">Profit by product</Link>
                </div>
                <dl class="grid grid-cols-2 gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-500">Product revenue</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ money(summary.profit.revenue) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Cost of goods</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ money(summary.profit.cost) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Profit</dt>
                        <dd class="font-semibold tabular-nums" :class="Number(summary.profit.profit) < 0 ? 'text-rose-700' : 'text-emerald-700'">{{ money(summary.profit.profit) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Margin</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ summary.profit.margin }}%</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Shipping charged</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ money(summary.profit.shipping) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Tax collected</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ money(summary.profit.tax) }}</dd>
                    </div>
                </dl>
                <p class="mt-4 text-xs text-slate-500">Product revenue after discounts and refunds, without tax and shipping, minus the cost price recorded on each order. Returned units put back in stock cost nothing.</p>
            </div>

            <div class="card p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="font-semibold text-slate-900">Discounts</h2>
                    <Link v-if="can('reports.view')" :href="reportLink('discounts')" class="text-sm text-indigo-600 hover:text-indigo-500">Discount report</Link>
                </div>
                <dl class="mb-4 grid grid-cols-3 gap-4 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Sale prices</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ money(summary.discounts.product) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Coupons</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ money(summary.discounts.coupon) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Orders with a coupon</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ summary.discounts.coupon_orders }}</dd>
                    </div>
                </dl>
                <TrendChart type="bar" :labels="labels" :series="discountSeries" :format="money" :axis-format="compactMoney" :height="180" />
                <ul v-if="summary.discounts.top_coupons.length" class="mt-3 flex flex-wrap gap-2 text-xs">
                    <li v-for="coupon in summary.discounts.top_coupons" :key="coupon.code" class="rounded-md bg-slate-100 px-2 py-1 text-slate-700">
                        <span class="font-mono font-semibold">{{ coupon.code }}</span> · {{ coupon.uses }}× · {{ money(coupon.discount) }}
                    </li>
                </ul>
            </div>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <div v-for="list in [
                { title: 'Best-selling products', rows: summary.best_sellers, value: (row: DashboardProductRow) => row.units, show: (row: DashboardProductRow) => `${row.units} units`, report: 'best-sellers' },
                { title: 'Top revenue products', rows: summary.top_revenue, value: (row: DashboardProductRow) => Number(row.revenue), show: (row: DashboardProductRow) => money(row.revenue), report: 'products' },
            ]" :key="list.title" class="card p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="font-semibold text-slate-900">{{ list.title }}</h2>
                    <Link v-if="can('reports.view')" :href="reportLink(list.report)" class="text-sm text-indigo-600 hover:text-indigo-500">View report</Link>
                </div>
                <ol class="space-y-3">
                    <li v-for="row in list.rows" :key="String(row.product_id ?? row.name)">
                        <div class="mb-1 flex items-baseline justify-between gap-3 text-sm">
                            <Link v-if="row.product_id && can('products.view')" :href="`/admin/products/${row.product_id}/edit`" class="truncate text-slate-800 hover:text-indigo-600">{{ row.name }}</Link>
                            <span v-else class="truncate text-slate-800">{{ row.name }}</span>
                            <span class="shrink-0 font-medium text-slate-900 tabular-nums">{{ list.show(row) }}</span>
                        </div>
                        <div class="h-1.5 rounded-full bg-slate-100">
                            <div class="h-1.5 rounded-full bg-[#257de0]" :style="{ width: share(list.rows, list.value, row) }" />
                        </div>
                    </li>
                    <li v-if="list.rows.length === 0" class="py-6 text-center text-sm text-slate-500">No sales in this period.</li>
                </ol>
            </div>
        </section>

        <section v-if="summary.inventory" class="card p-5">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">Inventory</h2>
                <Link :href="'/admin/inventory/report'" class="text-sm text-indigo-600 hover:text-indigo-500">Inventory report</Link>
            </div>
            <div class="grid gap-6 lg:grid-cols-3">
                <dl class="grid grid-cols-2 gap-4 text-sm lg:col-span-1">
                    <div>
                        <dt class="text-xs text-slate-500">Units in stock</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ summary.inventory.units.toLocaleString() }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Items</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ summary.inventory.items.toLocaleString() }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Value at cost</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ money(summary.inventory.cost_value) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Value at selling price</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">{{ money(summary.inventory.retail_value) }}</dd>
                    </div>
                </dl>
                <ul class="space-y-3 lg:col-span-2">
                    <li v-for="warehouse in summary.inventory.warehouses" :key="warehouse.name">
                        <div class="mb-1 flex justify-between gap-3 text-sm">
                            <span class="truncate text-slate-800">{{ warehouse.name }}</span>
                            <span class="shrink-0 text-slate-600 tabular-nums"><span class="font-medium text-slate-900">{{ warehouse.units.toLocaleString() }}</span> units · {{ money(warehouse.cost_value) }}</span>
                        </div>
                        <div class="h-1.5 rounded-full bg-slate-100">
                            <div class="h-1.5 rounded-full bg-[#00b894]" :style="{ width: `${Math.max(1, (warehouse.units / warehouseMax) * 100)}%` }" />
                        </div>
                    </li>
                </ul>
            </div>
        </section>

        <section class="grid gap-6 lg:grid-cols-3">
            <div v-if="summary.recent_orders" class="card overflow-hidden lg:col-span-2">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <h2 class="font-semibold text-slate-900">Recent orders</h2>
                    <Link href="/admin/orders" class="text-sm text-indigo-600 hover:text-indigo-500">View all</Link>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="order in summary.recent_orders" :key="order.id" class="hover:bg-slate-50">
                                <td class="table-td">
                                    <Link :href="`/admin/orders/${order.id}`" class="font-medium text-indigo-600 hover:text-indigo-500">{{ order.order_number }}</Link>
                                    <p class="text-xs text-slate-500">{{ formatDate(order.placed_at) }}</p>
                                </td>
                                <td class="table-td text-slate-700">{{ order.customer_name }}</td>
                                <td class="table-td"><AppBadge :color="orderStatusColor[order.status]">{{ order.status_label }}</AppBadge></td>
                                <td class="table-td text-right font-medium tabular-nums">{{ formatMoney(order.grand_total, order.currency) }}</td>
                            </tr>
                            <tr v-if="summary.recent_orders.length === 0">
                                <td class="table-td text-center text-slate-500">No orders yet.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="summary.recent_customers" class="card">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <h2 class="font-semibold text-slate-900">New customers</h2>
                    <Link href="/admin/customers" class="text-sm text-indigo-600 hover:text-indigo-500">View all</Link>
                </div>
                <ul class="divide-y divide-slate-100">
                    <li v-for="customer in summary.recent_customers" :key="customer.id" class="flex items-center justify-between gap-3 px-5 py-3">
                        <div class="min-w-0">
                            <Link :href="`/admin/customers/${customer.id}`" class="block truncate text-sm font-medium text-slate-800 hover:text-indigo-600">{{ customer.name }}</Link>
                            <p class="truncate text-xs text-slate-500">{{ customer.email }}</p>
                        </div>
                        <div class="shrink-0 text-right text-xs text-slate-500">
                            <p>{{ customer.orders_count }} {{ customer.orders_count === 1 ? 'order' : 'orders' }}</p>
                            <p>{{ formatDate(customer.created_at) }}</p>
                        </div>
                    </li>
                    <li v-if="summary.recent_customers.length === 0" class="px-5 py-6 text-center text-sm text-slate-500">No customers yet.</li>
                </ul>
            </div>
        </section>
    </div>
</template>
