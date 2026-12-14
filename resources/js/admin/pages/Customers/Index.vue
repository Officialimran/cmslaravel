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
import { formatDate, formatMoney, titleCase } from '@admin/lib/format';
import type { Customer, CustomerGroupOption, Paginated, UserStatus } from '@admin/types';

const props = defineProps<{
    customers: Paginated<Customer>;
    filters: Record<string, string> | unknown[];
    summary: { total: number; active: number; with_orders: number; new_this_month: number };
    groups: CustomerGroupOption[];
    currency: string;
}>();

const { can } = usePermissions();
const { filters, goTo } = useFilters({ search: '', status: '', customer_group_id: '', orders: '', sort: '' }, props.filters, {
    only: ['customers', 'filters'],
});

const hasFilters = computed(() => Object.entries(filters).some(([key, value]) => key !== 'sort' && value !== ''));

const statusColor: Record<UserStatus, 'green' | 'gray' | 'red'> = { active: 'green', inactive: 'gray', banned: 'red' };
</script>

<template>
    <Head title="Customers" />
    <PageHeader title="Customers" description="Shoppers with an account, their orders and spending.">
        <template #actions>
            <AppButton v-if="can('customers.create')" icon="plus" href="/admin/customers/create">Add customer</AppButton>
        </template>
    </PageHeader>

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div v-for="card in [
            { label: 'Customers', value: summary.total },
            { label: 'Active accounts', value: summary.active },
            { label: 'Have ordered', value: summary.with_orders },
            { label: 'New this month', value: summary.new_this_month },
        ]" :key="card.label" class="card p-4">
            <p class="text-xs font-medium text-slate-500">{{ card.label }}</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ card.value }}</p>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-5">
            <input v-model="filters.search" type="search" placeholder="Name, email or phone…" class="form-control" aria-label="Search customers" />
            <FormSelect
                v-model="filters.customer_group_id"
                :options="[{ value: '', label: 'Any group' }, ...groups.map((g) => ({ value: String(g.id), label: g.name })), { value: 'none', label: 'No group' }]"
                aria-label="Filter by group"
            />
            <FormSelect
                v-model="filters.status"
                :options="[
                    { value: '', label: 'Any status' },
                    { value: 'active', label: 'Active' },
                    { value: 'inactive', label: 'Inactive' },
                    { value: 'banned', label: 'Banned' },
                ]"
                aria-label="Filter by status"
            />
            <FormSelect
                v-model="filters.orders"
                :options="[
                    { value: '', label: 'With or without orders' },
                    { value: 'with', label: 'Have ordered' },
                    { value: 'without', label: 'Never ordered' },
                ]"
                aria-label="Filter by orders"
            />
            <FormSelect
                v-model="filters.sort"
                :options="[
                    { value: '', label: 'Newest first' },
                    { value: '-total_spent', label: 'Top spenders' },
                    { value: '-orders_count', label: 'Most orders' },
                    { value: '-last_order_at', label: 'Recently ordered' },
                    { value: 'name', label: 'Name A → Z' },
                ]"
                aria-label="Sort customers"
            />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Customer</th>
                        <th class="table-th">Group</th>
                        <th class="table-th text-right">Orders</th>
                        <th class="table-th text-right">Total spent</th>
                        <th class="table-th">Last order</th>
                        <th class="table-th">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="customers.data.length === 0" :empty-text="hasFilters ? 'No customers match these filters.' : 'No customers yet.'" />
                    <tr v-for="customer in customers.data" :key="customer.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <Link :href="`/admin/customers/${customer.id}`" class="font-medium text-slate-900 hover:text-indigo-600">{{ customer.name }}</Link>
                            <p class="text-xs text-slate-500">{{ customer.email }}<template v-if="customer.phone"> · {{ customer.phone }}</template></p>
                        </td>
                        <td class="table-td">{{ customer.customer_group?.name ?? '—' }}</td>
                        <td class="table-td text-right tabular-nums">{{ customer.orders_count ?? 0 }}</td>
                        <td class="table-td text-right whitespace-nowrap tabular-nums">{{ formatMoney(customer.total_spent ?? '0', currency) }}</td>
                        <td class="table-td whitespace-nowrap text-slate-500">{{ customer.last_order_at ? formatDate(customer.last_order_at) : '—' }}</td>
                        <td class="table-td">
                            <AppBadge :color="statusColor[customer.status]">{{ titleCase(customer.status) }}</AppBadge>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="customers.meta" @change="goTo" />
    </div>
</template>
