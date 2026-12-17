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
import type { Paginated, Template } from '@admin/types';

const props = defineProps<{
    templates: Paginated<Template>;
    filters: Record<string, string> | unknown[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', status: '' }, props.filters, { only: ['templates', 'filters'] });

/** Status is boolean server-side; the query string carries it as 1 / 0. */
const statusOptions = [
    { value: '', label: 'Any status' },
    { value: '1', label: 'Active' },
    { value: '0', label: 'Inactive' },
];

async function remove(template: Template): Promise<void> {
    if (await confirm.ask({ title: 'Delete template', message: `Delete "${template.name}"?`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/templates/${template.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Templates" />
    <PageHeader title="Templates" description="Reusable templates for your content.">
        <template #actions>
            <AppButton v-if="can('templates.create')" icon="plus" href="/admin/templates/create">New template</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-3">
            <input v-model="filters.search" type="search" placeholder="Search templates…" class="form-control" aria-label="Search templates" />
            <FormSelect v-model="filters.status" :options="statusOptions" aria-label="Filter by status" />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Name</th>
                        <th class="table-th">Description</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="4" :empty="templates.data.length === 0" />
                    <tr v-for="template in templates.data" :key="template.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <p class="truncate font-medium text-slate-900">{{ template.name }}</p>
                            <p class="truncate text-xs text-slate-500">/{{ template.slug }}</p>
                        </td>
                        <td class="table-td max-w-xs">
                            <p class="truncate text-slate-500">{{ template.description ?? '—' }}</p>
                        </td>
                        <td class="table-td">
                            <AppBadge :color="template.status ? 'green' : 'gray'">{{ template.status ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('templates.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/templates/${template.id}/edit`">Edit</AppButton>
                                <AppButton
                                    v-if="can('templates.delete')"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-rose-600 hover:text-rose-700"
                                    @click="remove(template)"
                                >
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="templates.meta" @change="goTo" />
    </div>
</template>
