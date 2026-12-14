<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDate } from '@admin/lib/format';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Page, Paginated } from '@admin/types';

const props = defineProps<{
    pages: Paginated<Page>;
    filters: Record<string, string> | unknown[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', status: '', sort: '' }, props.filters, { only: ['pages', 'filters'] });

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

function resetFilters(): void {
    filters.search = '';
    filters.status = '';
    filters.sort = '';
}

async function remove(page: Page): Promise<void> {
    if (await confirm.ask({ title: 'Delete page', message: `Delete "${page.title}"?`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/pages/${page.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Pages" />
    <PageHeader title="Pages" description="Website pages.">
        <template #actions>
            <AppButton v-if="can('pages.create')" icon="plus" href="/admin/pages/create">New page</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <input v-model="filters.search" type="search" placeholder="Search titles and slugs…" class="form-control" aria-label="Search pages" />
            <FormSelect
                v-model="filters.status"
                :options="[
                    { value: '', label: 'Any status' },
                    { value: 'active', label: 'Active' },
                    { value: 'inactive', label: 'Inactive' },
                ]"
                aria-label="Filter by status"
            />
            <FormSelect
                v-model="filters.sort"
                :options="[
                    { value: '', label: 'Newest first' },
                    { value: 'title', label: 'Title: A → Z' },
                    { value: '-updated_at', label: 'Recently updated' },
                    { value: '-published_at', label: 'Published: latest' },
                ]"
                aria-label="Sort pages"
            />
            <AppButton variant="secondary" :disabled="!hasFilters" @click="resetFilters">Clear filters</AppButton>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Title</th>
                        <th class="table-th">Status</th>
                        <th class="table-th">Published</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="4" :empty="pages.data.length === 0" />
                    <tr v-for="page in pages.data" :key="page.id" class="hover:bg-slate-50">
                        <td class="table-td max-w-sm">
                            <p class="truncate font-medium text-slate-900">{{ page.title }}</p>
                            <p class="truncate text-xs text-slate-500">/{{ page.slug }}</p>
                        </td>
                        <td class="table-td">
                            <AppBadge :color="page.status === 'active' ? 'green' : 'gray'">{{ page.status === 'active' ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td whitespace-nowrap text-slate-500">{{ formatDate(page.published_at) }}</td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('pages.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/pages/${page.id}/edit`">Edit</AppButton>
                                <AppButton v-if="can('pages.delete')" variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(page)">
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="pages.meta" @change="goTo" />
    </div>
</template>
