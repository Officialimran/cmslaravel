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
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDateTime } from '@admin/lib/format';
import type { Paginated, StockMovement, StockMovementTypeValue } from '@admin/types';

const props = defineProps<{
    movements: Paginated<StockMovement>;
    filters: Record<string, string> | unknown[];
    warehouses: { id: number; name: string; code: string }[];
    types: { value: StockMovementTypeValue; label: string }[];
    admins: { id: number; name: string }[];
    subject: { product_id: number; name: string; variation: string | null } | null;
}>();

const { can } = usePermissions();
const { filters, goTo } = useFilters(
    { search: '', warehouse_id: '', type: '', direction: '', admin_id: '', from: '', to: '', product_id: '', product_variation_id: '' },
    props.filters,
    { only: ['movements', 'filters', 'subject'] },
);

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

const typeColor: Record<StockMovementTypeValue, 'gray' | 'green' | 'red' | 'amber' | 'indigo' | 'sky'> = {
    initial: 'gray',
    stock_in: 'green',
    stock_out: 'red',
    adjustment: 'amber',
    transfer_in: 'sky',
    transfer_out: 'sky',
    sale: 'indigo',
    return: 'green',
    cancellation: 'green',
};

function clearSubject(): void {
    filters.product_id = '';
    filters.product_variation_id = '';
}

function resetFilters(): void {
    Object.keys(filters).forEach((key) => (filters[key as keyof typeof filters] = ''));
}
</script>

<template>
    <Head title="Stock movements" />
    <PageHeader title="Stock movements" description="Every change to stock, with who made it and why. Entries are permanent.">
        <template #actions>
            <AppButton v-if="can('inventory.adjust')" icon="plus" href="/admin/stock-movements/create">Stock entry</AppButton>
        </template>
    </PageHeader>

    <div v-if="subject" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm">
        <p class="text-indigo-900">
            History of <strong>{{ subject.name }}</strong><template v-if="subject.variation"> · {{ subject.variation }}</template>
        </p>
        <div class="flex gap-3">
            <Link :href="`/admin/products/${subject.product_id}/edit`" class="font-medium text-indigo-700 hover:underline">Edit product</Link>
            <button type="button" class="font-medium text-indigo-700 hover:underline" @click="clearSubject">Show all items</button>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <input v-model="filters.search" type="search" placeholder="Search item, SKU or reference…" class="form-control" aria-label="Search movements" />
            <FormSelect v-model="filters.warehouse_id" :options="[{ value: '', label: 'All warehouses' }, ...warehouses.map((w) => ({ value: String(w.id), label: w.name }))]" aria-label="Filter by warehouse" />
            <FormSelect v-model="filters.type" :options="[{ value: '', label: 'Any type' }, ...types.map((t) => ({ value: t.value, label: t.label }))]" aria-label="Filter by type" />
            <FormSelect
                v-model="filters.direction"
                :options="[
                    { value: '', label: 'In and out' },
                    { value: 'in', label: 'Stock added' },
                    { value: 'out', label: 'Stock removed' },
                ]"
                aria-label="Filter by direction"
            />
            <FormSelect v-model="filters.admin_id" :options="[{ value: '', label: 'Anyone' }, ...admins.map((a) => ({ value: String(a.id), label: a.name }))]" aria-label="Filter by admin" />
            <input v-model="filters.from" type="date" class="form-control" aria-label="From date" />
            <input v-model="filters.to" type="date" class="form-control" aria-label="To date" />
            <AppButton v-if="hasFilters" variant="ghost" icon="x" @click="resetFilters">Clear filters</AppButton>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Date</th>
                        <th class="table-th">Item</th>
                        <th class="table-th">Warehouse</th>
                        <th class="table-th">Type</th>
                        <th class="table-th text-right">Change</th>
                        <th class="table-th text-right">Balance</th>
                        <th class="table-th">Reason / reference</th>
                        <th class="table-th">By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="8" :empty="movements.data.length === 0" :empty-text="hasFilters ? 'No movements match these filters.' : 'No stock movements yet.'" />
                    <tr v-for="movement in movements.data" :key="movement.id" class="align-top hover:bg-slate-50">
                        <td class="table-td whitespace-nowrap text-slate-500">{{ formatDateTime(movement.created_at) }}</td>
                        <td class="table-td">
                            <p class="font-medium text-slate-900">{{ movement.product_name }}</p>
                            <p class="text-xs text-slate-500">
                                <template v-if="movement.variation_label">{{ movement.variation_label }} · </template>{{ movement.sku ?? 'No SKU' }}
                            </p>
                        </td>
                        <td class="table-td whitespace-nowrap">{{ movement.warehouse?.name ?? '—' }}</td>
                        <td class="table-td">
                            <AppBadge :color="typeColor[movement.type]">{{ movement.type_label }}</AppBadge>
                        </td>
                        <td class="table-td text-right font-semibold tabular-nums" :class="movement.quantity >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                            {{ movement.quantity > 0 ? '+' : '' }}{{ movement.quantity }}
                        </td>
                        <td class="table-td text-right tabular-nums">{{ movement.balance_after }}</td>
                        <td class="table-td">
                            <p>{{ movement.reason ?? '—' }}</p>
                            <p v-if="movement.reference" class="text-xs text-slate-500">
                                <Link v-if="movement.stock_transfer_id" :href="`/admin/stock-transfers/${movement.stock_transfer_id}`" class="text-indigo-600 hover:underline">{{ movement.reference }}</Link>
                                <template v-else>{{ movement.reference }}</template>
                            </p>
                            <p v-if="movement.note" class="text-xs text-slate-400">{{ movement.note }}</p>
                        </td>
                        <td class="table-td whitespace-nowrap text-slate-500">{{ movement.admin?.name ?? 'System' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="movements.meta" @change="goTo" />
    </div>
</template>
