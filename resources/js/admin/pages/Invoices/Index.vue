<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { formatDate, formatMoney } from '@admin/lib/format';
import { invoiceStatusColor } from '@admin/lib/orders';
import type { Invoice, InvoiceStatus, InvoiceType, Paginated } from '@admin/types';

const props = defineProps<{
    invoices: Paginated<Invoice>;
    filters: Record<string, string> | unknown[];
    totals: { invoiced: string; invoices: number; credited: string; credit_notes: number };
    types: { value: InvoiceType; label: string }[];
    statuses: { value: InvoiceStatus; label: string }[];
    currency: string;
}>();

const { filters, goTo } = useFilters({ search: '', type: '', status: '', from: '', to: '' }, props.filters, { only: ['invoices', 'filters', 'totals'] });

const money = (value: string | null | undefined, currency = props.currency): string => formatMoney(value, currency);
const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

function resetFilters(): void {
    Object.keys(filters).forEach((key) => (filters[key as keyof typeof filters] = ''));
}
</script>

<template>
    <Head title="Invoices" />
    <PageHeader title="Invoices" description="Invoices and credit notes for every order. Void documents are not counted in the totals." />

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <button type="button" class="card p-4 text-left transition hover:ring-indigo-300" @click="filters.type = 'invoice'">
            <p class="text-xs font-medium text-slate-500 uppercase">Invoiced · {{ totals.invoices }} {{ totals.invoices === 1 ? 'invoice' : 'invoices' }}</p>
            <p class="mt-1 text-xl font-semibold text-slate-900 tabular-nums">{{ money(totals.invoiced) }}</p>
        </button>
        <button type="button" class="card p-4 text-left transition hover:ring-indigo-300" @click="filters.type = 'credit_note'">
            <p class="text-xs font-medium text-slate-500 uppercase">Credited · {{ totals.credit_notes }} {{ totals.credit_notes === 1 ? 'credit note' : 'credit notes' }}</p>
            <p class="mt-1 text-xl font-semibold text-rose-600 tabular-nums">{{ money(totals.credited) }}</p>
        </button>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-5">
            <input v-model="filters.search" type="search" placeholder="Number, order or customer…" class="form-control lg:col-span-2" aria-label="Search invoices" />
            <FormSelect v-model="filters.type" :options="[{ value: '', label: 'Invoices and credit notes' }, ...types]" aria-label="Filter by type" />
            <FormSelect v-model="filters.status" :options="[{ value: '', label: 'Any status' }, ...statuses]" aria-label="Filter by status" />
            <div class="flex gap-2">
                <input v-model="filters.from" type="date" class="form-control" aria-label="Issued from" />
                <input v-model="filters.to" type="date" class="form-control" aria-label="Issued to" />
            </div>
        </div>
        <div v-if="hasFilters" class="border-b border-slate-200 px-4 py-2">
            <AppButton variant="ghost" size="sm" @click="resetFilters">Clear filters</AppButton>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Number</th>
                        <th class="table-th">Issued</th>
                        <th class="table-th">Order · customer</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Amount</th>
                        <th class="table-th text-right"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="invoices.data.length === 0" empty-text="No invoices match these filters." />
                    <tr v-for="invoice in invoices.data" :key="invoice.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <a :href="`/admin/invoices/${invoice.id}`" target="_blank" rel="noopener" class="font-medium text-indigo-600 hover:underline">{{ invoice.number }}</a>
                            <p class="text-xs text-slate-500">
                                {{ invoice.type_label }}<template v-if="invoice.credits_invoice"> for {{ invoice.credits_invoice }}</template>
                            </p>
                        </td>
                        <td class="table-td whitespace-nowrap text-slate-600">{{ formatDate(invoice.issued_at) }}</td>
                        <td class="table-td">
                            <Link v-if="invoice.order" :href="`/admin/orders/${invoice.order.id}`" class="font-medium text-slate-900 hover:underline">{{ invoice.order.order_number }}</Link>
                            <p class="text-xs text-slate-500">{{ invoice.customer_name }}</p>
                        </td>
                        <td class="table-td"><AppBadge :color="invoiceStatusColor[invoice.status]">{{ invoice.status_label }}</AppBadge></td>
                        <td class="table-td text-right font-medium whitespace-nowrap tabular-nums" :class="invoice.type === 'credit_note' ? 'text-rose-600' : 'text-slate-900'">
                            {{ invoice.type === 'credit_note' ? '−' : '' }}{{ money(invoice.grand_total, invoice.currency) }}
                        </td>
                        <td class="table-td text-right whitespace-nowrap">
                            <a :href="`/admin/invoices/${invoice.id}/pdf`" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-sm text-slate-600 hover:bg-slate-100" :aria-label="`Download ${invoice.number} as PDF`">
                                <AppIcon name="download" /> PDF
                            </a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <DataPagination :meta="invoices.meta" @change="goTo" />
    </div>
</template>
