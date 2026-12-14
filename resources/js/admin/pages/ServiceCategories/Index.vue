<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { ServiceCategory, Paginated } from '@admin/types';

const props = defineProps<{
    categories: Paginated<ServiceCategory>;
    filters: Record<string, string> | unknown[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', status: '' }, props.filters, { only: ['categories', 'filters'] });

const statusOptions: { value: string; label: string }[] = [
    { value: '1', label: 'Active' },
    { value: '0', label: 'Inactive' },
];

async function remove(category: ServiceCategory): Promise<void> {
    const message = category.services_count
        ? `"${category.name}" is assigned to ${category.services_count} service(s); they will be removed from this category.`
        : `Delete "${category.name}"?`;

    if (await confirm.ask({ title: 'Delete service category', message, confirmLabel: 'Delete' })) {
        router.delete(`/admin/service-categories/${category.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Service categories" />
    <PageHeader title="Service categories" description="Topics that service can be assigned to.">
        <template #actions>
            <AppButton v-if="can('service-categories.create')" icon="plus" href="/admin/service-categories/create">New category</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-3">
            <input v-model="filters.search" type="search" placeholder="Search categories…" class="form-control" aria-label="Search service categories" />
            <FormSelect
                v-model="filters.status"
                :options="[{ value: '', label: 'Any status' }, ...statusOptions]"
                aria-label="Filter by status"
            />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Name</th>
                        <th class="table-th">Description</th>
                        <th class="table-th">Services</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="5" :empty="categories.data.length === 0" />
                    <tr v-for="category in categories.data" :key="category.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <div class="flex items-center gap-3">
                                <img v-if="category.image_url" :src="category.image_url" alt="" class="size-10 shrink-0 rounded-md object-cover" loading="lazy" />
                                <div v-else class="size-10 shrink-0 rounded-md bg-slate-100" aria-hidden="true" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900">{{ category.name }}</p>
                                    <p class="truncate text-xs text-slate-500">/{{ category.slug }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="table-td max-w-xs">
                            <p class="truncate text-slate-500">{{ category.description ?? '—' }}</p>
                        </td>
                        <td class="table-td">{{ category.services_count ?? 0 }}</td>
                        <td class="table-td">
                            <AppBadge :color="category.status ? 'green' : 'gray'">
                                {{ category.status ? 'Active' : 'Inactive' }}
                            </AppBadge>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('service-categories.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/service-categories/${category.id}/edit`">Edit</AppButton>
                                <AppButton
                                    v-if="can('service-categories.delete')"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-rose-600 hover:text-rose-700"
                                    @click="remove(category)"
                                >
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="categories.meta" @change="goTo" />
    </div>
</template>
