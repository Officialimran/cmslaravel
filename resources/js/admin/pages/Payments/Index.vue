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
import { transactionStatusColor } from '@admin/lib/orders';
import type { Paginated, Payment, PaymentTransactionStatus, PaymentTransactionType } from '@admin/types';

const props = defineProps<{
    payments: Paginated<Payment>;
    filters: Record<string, string> | unknown[];
    totals: { received: string; refunded: string; pending: number };
    types: { value: PaymentTransactionType; label: string }[];
    statuses: { value: PaymentTransactionStatus; label: string }[];
    methods: { value: string; label: string }[];
    currency: string;
}>();

const { filters, goTo } = useFilters({ search: '', type: '', status: '', payment_method_id: '', from: '', to: '' }, props.filters, { only: ['payments', 'filters', 'totals'] });

const money = (value: string | null | undefined): string => formatMoney(value, props.currency);
const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

function resetFilters(): void {
    Object.keys(filters).forEach((key) => (filters[key as keyof typeof filters] = ''));
}
</script>

<template>
    <Head title="Payments" />
    <PageHeader title="Payments" description="Every payment and refund across all orders." />

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Received</p>
            <p class="mt-1 text-xl font-semibold text-slate-900 tabular-nums">{{ money(totals.received) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Refunded</p>
            <p class="mt-1 text-xl font-semibold text-rose-600 tabular-nums">{{ money(totals.refunded) }}</p>
        </div>
        <button type="button" class="card p-4 text-left transition hover:ring-indigo-300" @click="filters.status = 'pending'">
            <p class="text-xs font-medium text-slate-500 uppercase">Waiting for confirmation</p>
            <p class="mt-1 text-xl font-semibold text-amber-600 tabular-nums">{{ totals.pending }}</p>
        </button>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-6">
            <input v-model="filters.search" type="search" placeholder="Order, customer or transaction ID…" class="form-control lg:col-span-2" aria-label="Search payments" />
            <FormSelect v-model="filters.type" :options="[{ value: '', label: 'Payments and refunds' }, ...types]" aria-label="Filter by type" />
            <FormSelect v-model="filters.status" :options="[{ value: '', label: 'Any status' }, ...statuses]" aria-label="Filter by status" />
            <FormSelect v-model="filters.payment_method_id" :options="[{ value: '', label: 'Any method' }, ...methods]" aria-label="Filter by payment method" />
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
                        <th class="table-th">Date</th>
                        <th class="table-th">Order</th>
                        <th class="table-th">Type · method</th>
                        <th class="table-th">Reference</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="payments.data.length === 0" empty-text="No payments match these filters." />
                    <tr v-for="payment in payments.data" :key="payment.id" class="hover:bg-slate-50">
                        <td class="table-td whitespace-nowrap text-slate-600">{{ formatDateTime(payment.created_at) }}</td>
                        <td class="table-td">
                            <Link v-if="payment.order" :href="`/admin/orders/${payment.order.id}`" class="font-medium text-indigo-600 hover:underline">{{ payment.order.order_number }}</Link>
                            <p class="text-xs text-slate-500">{{ payment.order?.customer_name }}</p>
                        </td>
                        <td class="table-td">
                            <p class="text-slate-900">{{ payment.type_label }}</p>
                            <p class="text-xs text-slate-500">{{ payment.method_name }}<template v-if="payment.admin"> · {{ payment.admin }}</template></p>
                        </td>
                        <td class="table-td font-mono text-xs text-slate-600">{{ payment.transaction_id ?? '—' }}</td>
                        <td class="table-td"><AppBadge :color="transactionStatusColor[payment.status]">{{ payment.status_label }}</AppBadge></td>
                        <td class="table-td text-right font-medium whitespace-nowrap tabular-nums" :class="payment.type === 'refund' ? 'text-rose-600' : 'text-slate-900'">
                            {{ payment.type === 'refund' ? '−' : '' }}{{ money(payment.amount) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <DataPagination :meta="payments.meta" @change="goTo" />
    </div>
</template>
