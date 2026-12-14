<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { formatDate, formatMoney } from '@admin/lib/format';
import type { InventoryItem, InventorySummary, StockMovementTypeValue } from '@admin/types';

interface WarehouseValuation {
    id: number;
    name: string;
    code: string;
    status: number;
    is_default: boolean;
    items: number;
    units: number;
    cost_value: string;
    retail_value: string;
}

const props = defineProps<{
    report: {
        warehouses: WarehouseValuation[];
        movements: { type: StockMovementTypeValue; label: string; entries: number; units: number }[];
        from: string;
        to: string;
    };
    summary: InventorySummary;
    lowStock: InventoryItem[];
    currency: string;
}>();

const range = reactive({ from: props.report.from.slice(0, 10), to: props.report.to.slice(0, 10) });

const totalUnits = computed(() => props.report.warehouses.reduce((sum, warehouse) => sum + warehouse.units, 0));

/** Units leaving stock are shown as negative numbers. */
const outgoing: StockMovementTypeValue[] = ['stock_out', 'transfer_out', 'sale'];

function share(units: number): string {
    return totalUnits.value > 0 ? `${Math.round((units / totalUnits.value) * 100)}%` : '0%';
}

function apply(): void {
    router.get('/admin/inventory/report', { from: range.from, to: range.to }, { only: ['report'], preserveState: true, preserveScroll: true, replace: true });
}

function movementsUrl(type: StockMovementTypeValue): string {
    return `/admin/stock-movements?type=${type}&from=${range.from}&to=${range.to}`;
}
</script>

<template>
    <Head title="Inventory report" />
    <PageHeader title="Inventory report" description="Stock value per warehouse and stock movement over a period.">
        <template #actions>
            <AppButton variant="secondary" icon="archive" href="/admin/inventory">Stock levels</AppButton>
        </template>
    </PageHeader>

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Units in stock</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ summary.units.toLocaleString() }}</p>
            <p class="text-xs text-slate-500">{{ summary.items }} items tracked</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Stock value (cost)</p>
            <p class="mt-1 truncate text-2xl font-semibold text-slate-900">{{ formatMoney(summary.cost_value, currency) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Stock value (retail)</p>
            <p class="mt-1 truncate text-2xl font-semibold text-slate-900">{{ formatMoney(summary.retail_value, currency) }}</p>
        </div>
        <Link href="/admin/inventory?stock=alerts" class="card p-4 transition hover:ring-2 hover:ring-amber-200">
            <p class="text-xs font-medium text-slate-500">Stock alerts</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">
                <span class="text-amber-600">{{ summary.low_stock }}</span>
                <span class="text-base font-normal text-slate-400"> low · </span>
                <span class="text-rose-600">{{ summary.out_of_stock }}</span>
                <span class="text-base font-normal text-slate-400"> out</span>
            </p>
        </Link>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <div class="card overflow-hidden">
            <div class="border-b border-slate-200 p-4">
                <h2 class="font-semibold text-slate-900">Stock by warehouse</h2>
                <p class="text-sm text-slate-500">Current quantities, valued at cost and at regular price.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">Warehouse</th>
                            <th class="table-th text-right">Items</th>
                            <th class="table-th text-right">Units</th>
                            <th class="table-th text-right">Cost value</th>
                            <th class="table-th text-right">Retail value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="warehouse in report.warehouses" :key="warehouse.id">
                            <td class="table-td">
                                <Link :href="`/admin/inventory?warehouse_id=${warehouse.id}`" class="font-medium text-slate-900 hover:text-indigo-600">{{ warehouse.name }}</Link>
                                <p class="flex items-center gap-1.5 text-xs text-slate-500">
                                    {{ warehouse.code }}
                                    <AppBadge v-if="warehouse.is_default" color="indigo">Default</AppBadge>
                                    <AppBadge v-if="!warehouse.status" color="gray">Inactive</AppBadge>
                                </p>
                            </td>
                            <td class="table-td text-right tabular-nums">{{ warehouse.items }}</td>
                            <td class="table-td text-right tabular-nums">
                                {{ warehouse.units.toLocaleString() }}
                                <span class="block text-xs text-slate-400">{{ share(warehouse.units) }}</span>
                            </td>
                            <td class="table-td text-right tabular-nums">{{ formatMoney(warehouse.cost_value, currency) }}</td>
                            <td class="table-td text-right tabular-nums">{{ formatMoney(warehouse.retail_value, currency) }}</td>
                        </tr>
                        <tr v-if="report.warehouses.length === 0">
                            <td colspan="5" class="table-td text-center text-slate-500">No warehouses yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 p-4">
                <div>
                    <h2 class="font-semibold text-slate-900">Stock movement</h2>
                    <p class="text-sm text-slate-500">{{ formatDate(report.from) }} – {{ formatDate(report.to) }}</p>
                </div>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="apply">
                    <label class="text-xs text-slate-500">
                        From
                        <input v-model="range.from" type="date" class="form-control mt-1" />
                    </label>
                    <label class="text-xs text-slate-500">
                        To
                        <input v-model="range.to" type="date" class="form-control mt-1" />
                    </label>
                    <AppButton type="submit" variant="secondary">Apply</AppButton>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">Movement</th>
                            <th class="table-th text-right">Entries</th>
                            <th class="table-th text-right">Units</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="movement in report.movements" :key="movement.type">
                            <td class="table-td">
                                <Link :href="movementsUrl(movement.type)" class="text-slate-900 hover:text-indigo-600">{{ movement.label }}</Link>
                            </td>
                            <td class="table-td text-right tabular-nums">{{ movement.entries }}</td>
                            <td class="table-td text-right font-medium tabular-nums" :class="outgoing.includes(movement.type) || movement.units < 0 ? 'text-rose-600' : 'text-emerald-600'">
                                {{ movement.units > 0 ? '+' : '' }}{{ movement.units.toLocaleString() }}
                            </td>
                        </tr>
                        <tr v-if="report.movements.length === 0">
                            <td colspan="3" class="table-td text-center text-slate-500">No stock movement in this period.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card mt-6 overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-200 p-4">
            <div>
                <h2 class="font-semibold text-slate-900">Needs restocking</h2>
                <p class="text-sm text-slate-500">Items at or below their low-stock threshold.</p>
            </div>
            <AppButton variant="ghost" size="sm" href="/admin/inventory?stock=alerts">View all</AppButton>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Item</th>
                        <th class="table-th">SKU</th>
                        <th class="table-th text-right">In stock</th>
                        <th class="table-th text-right">Alert at</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="item in lowStock" :key="item.key">
                        <td class="table-td">
                            <p class="font-medium text-slate-900">{{ item.product_name }}</p>
                            <p v-if="item.variation_label" class="text-xs text-slate-500">{{ item.variation_label }}</p>
                        </td>
                        <td class="table-td text-slate-500">{{ item.sku ?? '—' }}</td>
                        <td class="table-td text-right font-semibold tabular-nums" :class="item.quantity === 0 ? 'text-rose-600' : 'text-amber-600'">{{ item.quantity }}</td>
                        <td class="table-td text-right tabular-nums text-slate-500">{{ item.low_stock_threshold }}</td>
                    </tr>
                    <tr v-if="lowStock.length === 0">
                        <td colspan="4" class="table-td text-center text-slate-500">Everything is well stocked.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
