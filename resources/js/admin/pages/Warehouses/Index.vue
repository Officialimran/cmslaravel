<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Paginated, Warehouse } from '@admin/types';

const props = defineProps<{ warehouses: Paginated<Warehouse>; filters: Record<string, string> | unknown[] }>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', status: '' }, props.filters, { only: ['warehouses', 'filters'] });

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

async function remove(warehouse: Warehouse): Promise<void> {
    if (await confirm.ask({ title: 'Delete warehouse', message: `Delete "${warehouse.name}"? Its stock history is kept.`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/warehouses/${warehouse.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Warehouses" />
    <PageHeader title="Warehouses" description="Locations that hold stock. Product form quantities go to the default warehouse.">
        <template #actions>
            <AppButton v-if="can('warehouses.create')" icon="plus" href="/admin/warehouses/create">New warehouse</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-3">
            <input v-model="filters.search" type="search" placeholder="Search name, code or city…" class="form-control sm:col-span-2" aria-label="Search warehouses" />
            <FormSelect
                v-model="filters.status"
                :options="[
                    { value: '', label: 'Any status' },
                    { value: '1', label: 'Active' },
                    { value: '0', label: 'Inactive' },
                ]"
                aria-label="Filter by status"
            />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Warehouse</th>
                        <th class="table-th">Location</th>
                        <th class="table-th">Contact</th>
                        <th class="table-th text-right">Items in stock</th>
                        <th class="table-th text-right">Units</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="7" :empty="warehouses.data.length === 0" :empty-text="hasFilters ? 'No warehouses match these filters.' : 'No warehouses yet.'" />
                    <tr v-for="warehouse in warehouses.data" :key="warehouse.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <p class="flex items-center gap-2 font-medium text-slate-900">
                                {{ warehouse.name }}
                                <AppBadge v-if="warehouse.is_default" color="indigo">Default</AppBadge>
                            </p>
                            <p class="text-xs text-slate-500">{{ warehouse.code }}</p>
                        </td>
                        <td class="table-td">
                            <p>{{ [warehouse.city, warehouse.country].filter(Boolean).join(', ') }}</p>
                            <p v-if="warehouse.address" class="text-xs text-slate-500">{{ warehouse.address }}</p>
                        </td>
                        <td class="table-td">
                            <p>{{ warehouse.contact_person ?? '—' }}</p>
                            <p v-if="warehouse.phone" class="text-xs text-slate-500">{{ warehouse.phone }}</p>
                        </td>
                        <td class="table-td text-right tabular-nums">
                            <Link :href="`/admin/inventory?warehouse_id=${warehouse.id}`" class="text-indigo-600 hover:underline">{{ warehouse.items_count ?? 0 }}</Link>
                        </td>
                        <td class="table-td text-right tabular-nums">{{ (warehouse.units ?? 0).toLocaleString() }}</td>
                        <td class="table-td">
                            <AppBadge :color="warehouse.status ? 'green' : 'gray'">{{ warehouse.status ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton variant="ghost" size="sm" icon="list" :href="`/admin/stock-movements?warehouse_id=${warehouse.id}`">History</AppButton>
                                <AppButton v-if="can('warehouses.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/warehouses/${warehouse.id}/edit`">Edit</AppButton>
                                <AppButton
                                    v-if="can('warehouses.delete') && !warehouse.is_default"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-rose-600 hover:text-rose-700"
                                    @click="remove(warehouse)"
                                >
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="warehouses.meta" @change="goTo" />
    </div>
</template>
