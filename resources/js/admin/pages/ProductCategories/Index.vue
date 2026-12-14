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
import { useConfirmStore } from '@admin/stores/confirm';
import type { CategoryTreeOption, Paginated, ProductCategory } from '@admin/types';

const props = defineProps<{
    categories: Paginated<ProductCategory>;
    filters: Record<string, string> | unknown[];
    parents: CategoryTreeOption[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', status: '', parent_id: '', sort: '' }, props.filters, { only: ['categories', 'filters'] });

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

function resetFilters(): void {
    for (const key of Object.keys(filters) as (keyof typeof filters)[]) {
        filters[key] = '';
    }
}

async function remove(category: ProductCategory): Promise<void> {
    const notes = [
        category.children_count ? `${category.children_count} sub-categories will move to the top level.` : '',
        category.products_count ? `${category.products_count} products will be removed from it (the products are kept).` : '',
    ].filter(Boolean);

    if (await confirm.ask({ title: 'Delete category', message: `Delete "${category.name}"? ${notes.join(' ')}`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/product-categories/${category.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Product categories" />
    <PageHeader title="Product categories" description="Organise products into a category tree for the store.">
        <template #actions>
            <AppButton v-if="can('product-categories.create')" icon="plus" href="/admin/product-categories/create">New category</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-5">
            <input v-model="filters.search" type="search" placeholder="Search categories…" class="form-control lg:col-span-2" aria-label="Search categories" />
            <FormSelect
                v-model="filters.parent_id"
                :options="[{ value: '', label: 'Any parent' }, { value: 'root', label: 'Top level only' }, ...parents.map((p) => ({ value: String(p.id), label: `${'— '.repeat(p.depth)}${p.name}` }))]"
                aria-label="Filter by parent"
            />
            <FormSelect
                v-model="filters.status"
                :options="[
                    { value: '', label: 'Any status' },
                    { value: '1', label: 'Active' },
                    { value: '0', label: 'Inactive' },
                ]"
                aria-label="Filter by status"
            />
            <div class="flex gap-2">
                <FormSelect
                    v-model="filters.sort"
                    class="flex-1"
                    :options="[
                        { value: '', label: 'Name A → Z' },
                        { value: '-name', label: 'Name Z → A' },
                        { value: 'position', label: 'Position' },
                        { value: '-products_count', label: 'Most products' },
                        { value: '-created_at', label: 'Newest' },
                    ]"
                    aria-label="Sort categories"
                />
                <AppButton variant="secondary" :disabled="!hasFilters" @click="resetFilters">Clear</AppButton>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Category</th>
                        <th class="table-th">Parent</th>
                        <th class="table-th">Products</th>
                        <th class="table-th">Sub-categories</th>
                        <th class="table-th">SEO</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="7" :empty="categories.data.length === 0" :empty-text="hasFilters ? 'No categories match these filters.' : 'No categories yet.'" />
                    <tr v-for="category in categories.data" :key="category.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <div class="flex items-center gap-3">
                                <img v-if="category.icon_url || category.image_url" :src="(category.icon_url || category.image_url)!" alt="" class="size-9 shrink-0 rounded-md object-cover" loading="lazy" />
                                <div v-else class="size-9 shrink-0 rounded-md bg-slate-100" aria-hidden="true" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900">{{ category.name }}</p>
                                    <p class="truncate text-xs text-slate-500">/{{ category.slug }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="table-td">{{ category.parent?.name ?? '—' }}</td>
                        <td class="table-td">{{ category.products_count ?? 0 }}</td>
                        <td class="table-td">{{ category.children_count ?? 0 }}</td>
                        <td class="table-td">
                            <AppBadge :color="category.meta_title && category.meta_description ? 'green' : 'amber'">
                                {{ category.meta_title && category.meta_description ? 'Complete' : 'Missing' }}
                            </AppBadge>
                        </td>
                        <td class="table-td">
                            <AppBadge :color="category.status ? 'green' : 'gray'">{{ category.status ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('product-categories.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/product-categories/${category.id}/edit`">Edit</AppButton>
                                <AppButton v-if="can('product-categories.delete')" variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(category)">Delete</AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="categories.meta" @change="goTo" />
    </div>
</template>
