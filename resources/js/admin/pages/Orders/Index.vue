<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { formatDateTime, formatMoney } from '@admin/lib/format';
import { orderStatusColor, paymentStatusColor } from '@admin/lib/orders';
import type { Order, OrderStatus, Paginated, PaymentStatus } from '@admin/types';

const props = defineProps<{
    orders: Paginated<Order>;
    filters: Record<string, string> | unknown[];
    statusCounts: Record<string, number>;
    statuses: { value: OrderStatus; label: string }[];
    paymentStatuses: { value: PaymentStatus; label: string }[];
    paymentMethods: { value: string; label: string }[];
    currency: string;
}>();

const { filters, goTo } = useFilters(
    { search: '', status: '', payment_status: '', payment_method: '', customer: '', from: '', to: '', user_id: '', sort: '' },
    props.filters,
    { only: ['orders', 'filters', 'statusCounts'] },
);

const hasFilters = computed(() => Object.entries(filters).some(([key, value]) => key !== 'status' && key !== 'sort' && value !== ''));

const tabs = computed(() => [{ value: '', label: 'All', count: props.statusCounts.all ?? 0 }, ...props.statuses.map((status) => ({ ...status, count: props.statusCounts[status.value] ?? 0 }))]);

function resetFilters(): void {
    Object.keys(filters).forEach((key) => {
        if (key !== 'status') {
            filters[key as keyof typeof filters] = '';
        }
    });
}
</script>

<template>
    <Head title="Orders" />
    <PageHeader title="Orders" description="Orders placed in the store. Prices are those charged at checkout." />

    <div class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200" role="tablist" aria-label="Order status">
        <button
            v-for="tab in tabs"
            :key="tab.value"
            type="button"
            role="tab"
            :aria-selected="filters.status === tab.value"
            class="-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition"
            :class="filters.status === tab.value ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'"
            @click="filters.status = tab.value"
        >
            {{ tab.label }}
            <span class="rounded-full bg-slate-100 px-1.5 text-xs text-slate-600 tabular-nums">{{ tab.count }}</span>
        </button>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <input v-model="filters.search" type="search" placeholder="Order number, name, email or phone…" class="form-control lg:col-span-2" aria-label="Search orders" />
            <FormSelect v-model="filters.payment_status" :options="[{ value: '', label: 'Any payment status' }, ...paymentStatuses]" aria-label="Filter by payment status" />
            <FormSelect v-model="filters.payment_method" :options="[{ value: '', label: 'Any payment method' }, ...paymentMethods]" aria-label="Filter by payment method" />
            <FormSelect
                v-model="filters.customer"
                :options="[
                    { value: '', label: 'All customers' },
                    { value: 'registered', label: 'Registered customers' },
                    { value: 'guest', label: 'Guest checkouts' },
                ]"
                aria-label="Filter by customer type"
            />
            <input v-model="filters.from" type="date" class="form-control" aria-label="Placed from" />
            <input v-model="filters.to" type="date" class="form-control" aria-label="Placed until" />
            <div class="flex gap-2">
                <FormSelect
                    v-model="filters.sort"
                    class="flex-1"
                    :options="[
                        { value: '', label: 'Newest first' },
                        { value: 'placed_at', label: 'Oldest first' },
                        { value: '-grand_total', label: 'Highest total' },
                        { value: 'grand_total', label: 'Lowest total' },
                    ]"
                    aria-label="Sort orders"
                />
                <AppButton v-if="hasFilters" variant="ghost" icon="x" aria-label="Clear filters" @click="resetFilters" />
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Order</th>
                        <th class="table-th">Customer</th>
                        <th class="table-th text-right">Items</th>
                        <th class="table-th text-right">Total</th>
                        <th class="table-th">Payment</th>
                        <th class="table-th">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="orders.data.length === 0" :empty-text="hasFilters || filters.status ? 'No orders match these filters.' : 'No orders yet.'" />
                    <tr v-for="order in orders.data" :key="order.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <Link :href="`/admin/orders/${order.id}`" class="font-medium text-indigo-600 hover:underline">{{ order.order_number }}</Link>
                            <p class="text-xs whitespace-nowrap text-slate-500">{{ formatDateTime(order.placed_at) }}</p>
                        </td>
                        <td class="table-td">
                            <p class="text-slate-900">{{ order.customer_name }}</p>
                            <p class="text-xs text-slate-500">
                                {{ order.customer_email }}
                                <AppBadge v-if="order.is_guest" color="gray" class="ml-1">Guest</AppBadge>
                            </p>
                        </td>
                        <td class="table-td text-right tabular-nums">{{ order.items_count }}</td>
                        <td class="table-td text-right font-medium whitespace-nowrap tabular-nums">{{ formatMoney(order.grand_total, order.currency) }}</td>
                        <td class="table-td">
                            <p class="text-sm whitespace-nowrap">{{ order.payment_method_label }}</p>
                            <AppBadge :color="paymentStatusColor[order.payment_status]">{{ order.payment_status_label }}</AppBadge>
                        </td>
                        <td class="table-td">
                            <AppBadge :color="orderStatusColor[order.status]">{{ order.status_label }}</AppBadge>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="orders.meta" @change="goTo" />
    </div>
</template>
