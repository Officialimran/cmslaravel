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
import { formatDate, formatMoney } from '@admin/lib/format';
import { returnStatusColor } from '@admin/lib/orders';
import type { Paginated, ReturnRequest, ReturnStatus, ReturnType } from '@admin/types';

const props = defineProps<{
    returns: Paginated<ReturnRequest>;
    filters: Record<string, string> | unknown[];
    counts: Partial<Record<ReturnStatus, number>> | unknown[];
    statuses: { value: ReturnStatus; label: string }[];
    reasons: { value: string; label: string }[];
    types: { value: ReturnType; label: string }[];
    currency: string;
}>();

const { filters, goTo } = useFilters({ search: '', status: '', reason: '', type: '', from: '', to: '' }, props.filters, { only: ['returns', 'filters', 'counts'] });

const money = (value: string | null | undefined, currency = props.currency): string => formatMoney(value, currency);
const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));
const count = (status: ReturnStatus): number => (Array.isArray(props.counts) ? 0 : (props.counts[status] ?? 0));
const units = (entry: ReturnRequest): number => (entry.items ?? []).reduce((sum, item) => sum + item.quantity, 0);

function resetFilters(): void {
    Object.keys(filters).forEach((key) => (filters[key as keyof typeof filters] = ''));
}
</script>

<template>
    <Head title="Returns" />
    <PageHeader title="Returns" description="Return and refund requests. Open an order to start a return on a customer's behalf." />

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <button type="button" class="card p-4 text-left transition hover:ring-indigo-300" @click="filters.status = 'requested'">
            <p class="text-xs font-medium text-slate-500 uppercase">Waiting for review</p>
            <p class="mt-1 text-xl font-semibold text-amber-600 tabular-nums">{{ count('requested') }}</p>
        </button>
        <button type="button" class="card p-4 text-left transition hover:ring-indigo-300" @click="filters.status = 'approved'">
            <p class="text-xs font-medium text-slate-500 uppercase">Approved, not finished</p>
            <p class="mt-1 text-xl font-semibold text-sky-600 tabular-nums">{{ count('approved') + count('received') }}</p>
        </button>
        <button type="button" class="card p-4 text-left transition hover:ring-indigo-300" @click="filters.status = 'completed'">
            <p class="text-xs font-medium text-slate-500 uppercase">Completed</p>
            <p class="mt-1 text-xl font-semibold text-emerald-600 tabular-nums">{{ count('completed') }}</p>
        </button>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-6">
            <input v-model="filters.search" type="search" placeholder="Return, order or customer…" class="form-control lg:col-span-2" aria-label="Search returns" />
            <FormSelect v-model="filters.status" :options="[{ value: '', label: 'Any status' }, ...statuses]" aria-label="Filter by status" />
            <FormSelect v-model="filters.reason" :options="[{ value: '', label: 'Any reason' }, ...reasons]" aria-label="Filter by reason" />
            <FormSelect v-model="filters.type" :options="[{ value: '', label: 'Any type' }, ...types]" aria-label="Filter by type" />
            <div class="flex gap-2">
                <input v-model="filters.from" type="date" class="form-control" aria-label="From" />
                <input v-model="filters.to" type="date" class="form-control" aria-label="To" />
            </div>
        </div>
        <div v-if="hasFilters" class="border-b border-slate-200 px-4 py-2">
            <AppButton variant="ghost" size="sm" @click="resetFilters">Clear filters</AppButton>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Return</th>
                        <th class="table-th">Order · customer</th>
                        <th class="table-th">Reason</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Items</th>
                        <th class="table-th text-right">Value · refunded</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="returns.data.length === 0" empty-text="No returns match these filters." />
                    <tr v-for="entry in returns.data" :key="entry.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <Link :href="`/admin/returns/${entry.id}`" class="font-medium text-indigo-600 hover:underline">{{ entry.return_number }}</Link>
                            <p class="text-xs text-slate-500">{{ formatDate(entry.created_at) }} · {{ entry.type_label }}</p>
                        </td>
                        <td class="table-td">
                            <Link v-if="entry.order" :href="`/admin/orders/${entry.order.id}`" class="font-medium text-slate-900 hover:underline">{{ entry.order.order_number }}</Link>
                            <p class="text-xs text-slate-500">{{ entry.order?.customer_name }}</p>
                        </td>
                        <td class="table-td text-slate-600">{{ entry.reason_label }}</td>
                        <td class="table-td"><AppBadge :color="returnStatusColor[entry.status]">{{ entry.status_label }}</AppBadge></td>
                        <td class="table-td text-right tabular-nums">{{ units(entry) }}</td>
                        <td class="table-td text-right whitespace-nowrap tabular-nums">
                            <p class="text-slate-900">{{ money(entry.items_total, entry.currency) }}</p>
                            <p v-if="entry.refund_amount !== null" class="text-xs text-rose-600">−{{ money(entry.refund_amount, entry.currency) }}</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <DataPagination :meta="returns.meta" @change="goTo" />
    </div>
</template>
