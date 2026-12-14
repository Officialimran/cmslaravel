<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { formatDateTime } from '@admin/lib/format';
import { orderStatusColor, shipmentStatusColor } from '@admin/lib/orders';
import type { Paginated, Shipment, ShipmentStatus } from '@admin/types';

const props = defineProps<{
    shipments: Paginated<Shipment>;
    filters: Record<string, string> | unknown[];
    statusCounts: Record<string, number>;
    statuses: { value: ShipmentStatus; label: string }[];
    couriers: { value: string; label: string }[];
}>();

const { filters, goTo } = useFilters({ search: '', status: '', courier_id: '', from: '', to: '' }, props.filters, { only: ['shipments', 'filters', 'statusCounts'] });

const tabs = computed(() => [
    { value: '', label: 'All', count: Object.values(props.statusCounts).reduce((sum, count) => sum + count, 0) },
    ...props.statuses.map((status) => ({ ...status, count: props.statusCounts[status.value] ?? 0 })),
]);
</script>

<template>
    <Head title="Shipments" />
    <PageHeader title="Shipments" description="Parcels handed to couriers. Create shipments and update tracking from the order page." />

    <div class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200" role="tablist" aria-label="Shipment status">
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
            <input v-model="filters.search" type="search" placeholder="Tracking number, order, customer or phone…" class="form-control lg:col-span-2" aria-label="Search shipments" />
            <FormSelect v-model="filters.courier_id" :options="[{ value: '', label: 'Any courier' }, ...couriers]" aria-label="Filter by courier" />
            <div class="flex gap-2">
                <input v-model="filters.from" type="date" class="form-control" aria-label="From" />
                <input v-model="filters.to" type="date" class="form-control" aria-label="To" />
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Created</th>
                        <th class="table-th">Order</th>
                        <th class="table-th">Courier · tracking</th>
                        <th class="table-th">Shipment</th>
                        <th class="table-th">Order status</th>
                        <th class="table-th">Delivered</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="shipments.data.length === 0" empty-text="No shipments match these filters." />
                    <tr v-for="shipment in shipments.data" :key="shipment.id" class="hover:bg-slate-50">
                        <td class="table-td whitespace-nowrap text-slate-600">{{ formatDateTime(shipment.created_at) }}</td>
                        <td class="table-td">
                            <Link v-if="shipment.order" :href="`/admin/orders/${shipment.order.id}`" class="font-medium text-indigo-600 hover:underline">{{ shipment.order.order_number }}</Link>
                            <p class="text-xs text-slate-500">{{ shipment.order?.customer_name }}</p>
                        </td>
                        <td class="table-td">
                            <p class="text-slate-900">{{ shipment.courier_name ?? '—' }}</p>
                            <a v-if="shipment.tracking_url" :href="shipment.tracking_url" target="_blank" rel="noopener" class="font-mono text-xs text-indigo-600 hover:underline">{{ shipment.tracking_number }}</a>
                            <p v-else class="font-mono text-xs text-slate-500">{{ shipment.tracking_number ?? 'No tracking number' }}</p>
                        </td>
                        <td class="table-td"><AppBadge :color="shipmentStatusColor[shipment.status]">{{ shipment.status_label }}</AppBadge></td>
                        <td class="table-td">
                            <AppBadge v-if="shipment.order" :color="orderStatusColor[shipment.order.status]">{{ shipment.order.status_label }}</AppBadge>
                        </td>
                        <td class="table-td whitespace-nowrap text-slate-600">{{ shipment.delivered_at ? formatDateTime(shipment.delivered_at) : '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <DataPagination :meta="shipments.meta" @change="goTo" />
    </div>
</template>
