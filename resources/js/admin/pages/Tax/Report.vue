<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { formatDate, formatMoney } from '@admin/lib/format';
import type { TaxReport } from '@admin/types';

const props = defineProps<{ report: TaxReport; filters: { from: string; to: string }; currency: string }>();

const range = reactive({ ...props.filters });
const money = (value: string): string => formatMoney(value, props.currency);

function apply(): void {
    router.get('/admin/tax/report', range, { preserveState: true });
}
</script>

<template>
    <Head title="Tax report" />
    <PageHeader title="Tax report" description="Tax recorded on orders placed in the period, at the rates that applied when each order was placed. Cancelled, failed and refunded orders are left out." />

    <form class="card mb-6 flex flex-wrap items-end gap-3 p-4" @submit.prevent="apply">
        <label class="text-sm">
            <span class="form-label">From</span>
            <input v-model="range.from" type="date" class="form-control" />
        </label>
        <label class="text-sm">
            <span class="form-label">To</span>
            <input v-model="range.to" type="date" class="form-control" />
        </label>
        <AppButton type="submit">Show</AppButton>
    </form>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Orders</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ report.orders }}</p>
            <p class="text-xs text-slate-500">{{ money(report.sales) }} in sales</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Tax on items</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ money(report.items_tax) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Tax on shipping</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ money(report.shipping_tax) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Total tax</p>
            <p class="mt-1 text-xl font-semibold text-indigo-600 tabular-nums">{{ money(report.tax_total) }}</p>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <div class="card overflow-hidden">
            <h2 class="border-b border-slate-200 px-5 py-3 font-semibold text-slate-900">By rate (items)</h2>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Rate</th>
                        <th class="table-th text-right">Orders</th>
                        <th class="table-th text-right">Taxable amount</th>
                        <th class="table-th text-right">Tax</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="row in report.rates" :key="`${row.label}-${row.rate}`">
                        <td class="table-td">{{ row.label }} <span class="text-slate-400">({{ Number(row.rate) }}%)</span></td>
                        <td class="table-td text-right tabular-nums">{{ row.orders }}</td>
                        <td class="table-td text-right tabular-nums">{{ money(row.taxable) }}</td>
                        <td class="table-td text-right font-medium tabular-nums">{{ money(row.tax) }}</td>
                    </tr>
                    <tr v-if="report.rates.length === 0">
                        <td colspan="4" class="table-td text-center text-slate-500">No tax in this period.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="card overflow-hidden">
            <h2 class="border-b border-slate-200 px-5 py-3 font-semibold text-slate-900">By day</h2>
            <div class="max-h-[28rem] overflow-y-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="day in [...report.days].reverse()" :key="day.date">
                            <td class="table-td">{{ formatDate(day.date) }}</td>
                            <td class="table-td text-right text-slate-500 tabular-nums">{{ day.orders }} orders</td>
                            <td class="table-td text-right font-medium tabular-nums">{{ money(day.tax) }}</td>
                        </tr>
                        <tr v-if="report.days.length === 0">
                            <td colspan="3" class="table-td text-center text-slate-500">No orders in this period.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
