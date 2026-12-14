<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import DateRangeFilter, { type RangeFilters } from '@admin/components/charts/DateRangeFilter.vue';
import TrendChart from '@admin/components/charts/TrendChart.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { formatDate, formatMoney } from '@admin/lib/format';
import type { ReportColumn, ReportPeriodFilters, ReportResult, ReportRow, ReportSection, ReportTable } from '@admin/types';

const props = defineProps<{
    report: ReportResult;
    filters: ReportPeriodFilters;
    currency: string;
    reports: ReportSection[];
    canExport: boolean;
}>();

const PAGE_SIZE = 25;
const loading = ref(false);
const hasDates = computed(() => props.report.key !== 'low-stock');

const money = (value: string | number): string => formatMoney(value, props.currency);
const compactMoney = (value: number): string =>
    Math.abs(value) < 10_000 ? money(value).replace(/[.,]00$/, '') : new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: 1 }).format(value);

function display(value: string | number | null | undefined, type: ReportColumn['type']): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    switch (type) {
        case 'money':
            return typeof value === 'number' || /^-?\d+(\.\d+)?$/.test(value) ? money(value) : String(value);
        case 'percent':
            return typeof value === 'number' ? `${value}%` : String(value);
        case 'number':
            return typeof value === 'number' ? value.toLocaleString() : String(value);
        case 'date':
            return /^\d{4}-\d{2}-\d{2}/.test(String(value)) ? formatDate(String(value)) : String(value);
        default:
            return String(value);
    }
}

const isNumeric = (type: ReportColumn['type']): boolean => type === 'money' || type === 'number' || type === 'percent';

function apply(filters: RangeFilters): void {
    router.get(`/admin/reports/${props.report.key}`, { ...filters }, {
        preserveState: true,
        preserveScroll: true,
        only: ['report', 'filters'],
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

function exportUrl(format: 'csv' | 'xlsx' | 'pdf'): string {
    const query = new URLSearchParams({ from: props.filters.from, to: props.filters.to, group: props.filters.group });

    return `/admin/reports/${props.report.key}/export/${format}?${query.toString()}`;
}

function switchReport(key: string): void {
    router.get(`/admin/reports/${key}`, hasDates.value ? { ...props.filters } : {});
}

/* Table state per table: search text, sort column and direction, current page. */
interface TableState {
    search: string;
    sort: string | null;
    direction: 'asc' | 'desc';
    page: number;
}

const states = reactive<TableState[]>([]);

watch(
    () => props.report,
    (report) => {
        states.splice(0, states.length, ...report.tables.map(() => ({ search: '', sort: null, direction: 'desc' as const, page: 1 })));
    },
    { immediate: true },
);

/** The table's state (created when first needed). */
function stateOf(index: number): TableState {
    while (states.length <= index) {
        states.push({ search: '', sort: null, direction: 'desc', page: 1 });
    }

    return states[index] as TableState;
}

function sortBy(index: number, column: ReportColumn): void {
    const state = stateOf(index);

    if (state.sort === column.key) {
        state.direction = state.direction === 'asc' ? 'desc' : 'asc';
    } else {
        state.sort = column.key;
        state.direction = isNumeric(column.type) ? 'desc' : 'asc';
    }

    state.page = 1;
}

function visibleRows(table: ReportTable, index: number): ReportRow[] {
    const state = stateOf(index);
    const needle = state.search.trim().toLowerCase();
    let rows = needle
        ? table.rows.filter((row) => table.columns.some((column) => !isNumeric(column.type) && String(row[column.key] ?? '').toLowerCase().includes(needle)))
        : [...table.rows];

    if (state.sort) {
        const column = table.columns.find((item) => item.key === state.sort);
        const numeric = column ? isNumeric(column.type) : false;
        const key = state.sort;
        const sign = state.direction === 'asc' ? 1 : -1;

        rows = rows.sort((a, b) => {
            const left = a[key];
            const right = b[key];

            if (numeric) {
                return (Number(left ?? 0) - Number(right ?? 0)) * sign;
            }

            return String(left ?? '').localeCompare(String(right ?? '')) * sign;
        });
    }

    return rows;
}

const pageOf = (rows: ReportRow[], index: number): ReportRow[] => rows.slice((stateOf(index).page - 1) * PAGE_SIZE, stateOf(index).page * PAGE_SIZE);
const pageCount = (rows: ReportRow[]): number => Math.max(1, Math.ceil(rows.length / PAGE_SIZE));

/* Chart: time series (line/bar) or the top items as horizontal bars. */
const EMPTY_TABLE: ReportTable = { title: null, columns: [], rows: [], totals: null };
const chartTable = computed<ReportTable>(() => props.report.tables[0] ?? EMPTY_TABLE);
const chartLabels = computed(() => {
    const chart = props.report.chart;

    return chart ? chartTable.value.rows.map((row) => String(row[chart.x] ?? '')) : [];
});
const chartSeries = computed(() =>
    (props.report.chart?.series ?? []).map((key) => ({
        label: chartTable.value.columns.find((column) => column.key === key)?.label ?? key,
        values: chartTable.value.rows.map((row) => Number(row[key] ?? 0)),
    })),
);
const chartIsMoney = computed(() => {
    const first = props.report.chart?.series[0];

    return chartTable.value.columns.find((column) => column.key === first)?.type === 'money';
});
const topBars = computed(() => {
    const chart = props.report.chart;
    const key = chart?.series[0];

    if (chart?.type !== 'hbar' || key === undefined) {
        return [];
    }

    const rows = chartTable.value.rows.slice(0, 10);
    const max = Math.max(1, ...rows.map((row) => Number(row[key] ?? 0)));

    return rows.map((row) => ({ label: String(row[chart.x] ?? ''), value: Number(row[key] ?? 0), width: `${Math.max(2, (Number(row[key] ?? 0) / max) * 100)}%` }));
});
</script>

<template>
    <Head :title="`${report.title} report`" />
    <PageHeader :title="`${report.title} report`" :description="report.description">
        <template #actions>
            <select class="form-control py-2 text-sm" :value="report.key" aria-label="Switch report" @change="switchReport(($event.target as HTMLSelectElement).value)">
                <optgroup v-for="section in reports" :key="section.section" :label="section.section">
                    <option v-for="item in section.reports" :key="item.key" :value="item.key">{{ item.title }}</option>
                </optgroup>
            </select>
            <template v-if="canExport">
                <a
                    v-for="format in [
                        { key: 'csv', label: 'CSV' },
                        { key: 'xlsx', label: 'Excel' },
                        { key: 'pdf', label: 'PDF' },
                    ] as const"
                    :key="format.key"
                    :href="exportUrl(format.key)"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    download
                >
                    <AppIcon name="download" class="size-4" />
                    {{ format.label }}
                </a>
            </template>
        </template>
    </PageHeader>

    <div class="mb-4 text-sm">
        <Link href="/admin/reports" class="inline-flex items-center gap-1 text-slate-500 hover:text-slate-700"><AppIcon name="arrowLeft" class="size-4" /> All reports</Link>
    </div>

    <DateRangeFilter v-if="hasDates" :filters="filters" :show-group="report.periodic" :loading="loading" class="mb-6" @apply="apply" />

    <div class="space-y-6" :class="{ 'opacity-60 transition-opacity': loading }">
        <div v-if="report.summary.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="figure in report.summary" :key="figure.label" class="card p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">{{ figure.label }}</p>
                <p class="mt-1 text-xl font-semibold text-slate-900 tabular-nums">{{ display(figure.value, figure.type) || '0' }}</p>
            </div>
        </div>

        <div v-if="report.chart && report.chart.type !== 'hbar' && chartTable.rows.length > 1" class="card p-5">
            <TrendChart
                :type="report.chart.type === 'bar' ? 'bar' : 'line'"
                :labels="chartLabels"
                :series="chartSeries"
                :format="chartIsMoney ? money : (value: number) => value.toLocaleString()"
                :axis-format="chartIsMoney ? compactMoney : undefined"
            />
        </div>

        <div v-if="topBars.length" class="card p-5">
            <h2 class="mb-4 text-sm font-semibold text-slate-900">Top 10 by units sold</h2>
            <ol class="space-y-2.5">
                <li v-for="bar in topBars" :key="bar.label" class="grid grid-cols-[minmax(0,14rem)_1fr_auto] items-center gap-3 text-sm">
                    <span class="truncate text-slate-700">{{ bar.label }}</span>
                    <span class="h-2 rounded-full bg-slate-100"><span class="block h-2 rounded-full bg-[#257de0]" :style="{ width: bar.width }" /></span>
                    <span class="font-medium text-slate-900 tabular-nums">{{ bar.value.toLocaleString() }}</span>
                </li>
            </ol>
        </div>

        <div v-for="(table, index) in report.tables" :key="`${report.key}-${index}`" class="card overflow-hidden">
            <div v-if="table.title || table.rows.length > 10" class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-3">
                <h2 class="font-semibold text-slate-900">{{ table.title ?? `${table.rows.length} rows` }}</h2>
                <label v-if="table.rows.length > 10" class="relative">
                    <span class="sr-only">Search</span>
                    <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                    <input v-model="stateOf(index).search" type="search" placeholder="Search…" class="form-control py-1.5 pl-8 text-sm" @input="stateOf(index).page = 1" />
                </label>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th v-for="column in table.columns" :key="column.key" class="table-th whitespace-nowrap" :class="{ 'text-right': isNumeric(column.type) }">
                                <button type="button" class="inline-flex items-center gap-1 hover:text-slate-900" @click="sortBy(index, column)">
                                    {{ column.label }}
                                    <AppIcon v-if="stateOf(index).sort === column.key" :name="stateOf(index).direction === 'asc' ? 'arrowUp' : 'arrowDown'" class="size-3" />
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="(row, rowIndex) in pageOf(visibleRows(table, index), index)" :key="rowIndex" class="hover:bg-slate-50">
                            <td
                                v-for="column in table.columns"
                                :key="column.key"
                                class="table-td whitespace-nowrap"
                                :class="{
                                    'text-right tabular-nums': isNumeric(column.type),
                                    'text-rose-700': column.type === 'money' && Number(row[column.key]) < 0,
                                    'max-w-xs truncate': column.type === 'text',
                                }"
                                :title="column.type === 'text' ? String(row[column.key] ?? '') : undefined"
                            >
                                {{ display(row[column.key], column.type) }}
                            </td>
                        </tr>
                        <tr v-if="visibleRows(table, index).length === 0">
                            <td :colspan="table.columns.length" class="table-td py-10 text-center text-slate-500">
                                {{ stateOf(index).search ? 'Nothing matches your search.' : 'Nothing to show for this period.' }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="table.totals && table.rows.length" class="border-t-2 border-slate-200 bg-slate-50 font-semibold">
                        <tr>
                            <td v-for="column in table.columns" :key="column.key" class="table-td whitespace-nowrap" :class="{ 'text-right tabular-nums': isNumeric(column.type) }">
                                {{ display(table.totals?.[column.key], column.type) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div v-if="pageCount(visibleRows(table, index)) > 1" class="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-sm text-slate-600">
                <span>Page {{ stateOf(index).page }} of {{ pageCount(visibleRows(table, index)) }} · {{ visibleRows(table, index).length }} rows</span>
                <div class="flex gap-2">
                    <button type="button" class="rounded-md border border-slate-300 px-3 py-1 disabled:opacity-40" :disabled="stateOf(index).page === 1" @click="stateOf(index).page--">Previous</button>
                    <button
                        type="button"
                        class="rounded-md border border-slate-300 px-3 py-1 disabled:opacity-40"
                        :disabled="stateOf(index).page >= pageCount(visibleRows(table, index))"
                        @click="stateOf(index).page++"
                    >
                        Next
                    </button>
                </div>
            </div>
        </div>

        <ul v-if="report.notes.length" class="space-y-1 text-xs text-slate-500">
            <li v-for="note in report.notes" :key="note" class="flex gap-1.5"><AppIcon name="info" class="mt-0.5 size-3.5 shrink-0" />{{ note }}</li>
        </ul>
    </div>
</template>
