<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDateTime } from '@admin/lib/format';
import type { Paginated, StockTransfer } from '@admin/types';

const props = defineProps<{
    transfers: Paginated<StockTransfer>;
    filters: Record<string, string> | unknown[];
    warehouses: { id: number; name: string; code: string }[];
}>();

const { can } = usePermissions();
const { filters, goTo } = useFilters({ search: '', warehouse_id: '' }, props.filters, { only: ['transfers', 'filters'] });

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));
</script>

<template>
    <Head title="Stock transfers" />
    <PageHeader title="Stock transfers" description="Stock moved between warehouses.">
        <template #actions>
            <AppButton v-if="can('inventory.transfer')" icon="plus" href="/admin/stock-transfers/create">New transfer</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-3">
            <input v-model="filters.search" type="search" placeholder="Search transfer number, reference, item or SKU…" class="form-control sm:col-span-2" aria-label="Search transfers" />
            <FormSelect v-model="filters.warehouse_id" :options="[{ value: '', label: 'Any warehouse' }, ...warehouses.map((w) => ({ value: String(w.id), label: w.name }))]" aria-label="Filter by warehouse" />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Transfer</th>
                        <th class="table-th">From → To</th>
                        <th class="table-th text-right">Items</th>
                        <th class="table-th text-right">Units</th>
                        <th class="table-th">Reference</th>
                        <th class="table-th">By</th>
                        <th class="table-th">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="7" :empty="transfers.data.length === 0" :empty-text="hasFilters ? 'No transfers match these filters.' : 'No stock transfers yet.'" />
                    <tr v-for="transfer in transfers.data" :key="transfer.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <Link :href="`/admin/stock-transfers/${transfer.id}`" class="font-medium text-indigo-600 hover:underline">{{ transfer.transfer_number }}</Link>
                        </td>
                        <td class="table-td whitespace-nowrap">{{ transfer.from_warehouse?.name ?? '—' }} → {{ transfer.to_warehouse?.name ?? '—' }}</td>
                        <td class="table-td text-right tabular-nums">{{ transfer.items_count ?? 0 }}</td>
                        <td class="table-td text-right tabular-nums">{{ transfer.total_quantity }}</td>
                        <td class="table-td text-slate-500">{{ transfer.reference ?? '—' }}</td>
                        <td class="table-td text-slate-500">{{ transfer.admin?.name ?? 'System' }}</td>
                        <td class="table-td whitespace-nowrap text-slate-500">{{ formatDateTime(transfer.transferred_at) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="transfers.meta" @change="goTo" />
    </div>
</template>
