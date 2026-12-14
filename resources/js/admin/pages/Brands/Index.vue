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
import type { Brand, Paginated } from '@admin/types';

const props = defineProps<{ brands: Paginated<Brand>; filters: Record<string, string> | unknown[] }>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', status: '', sort: '' }, props.filters, { only: ['brands', 'filters'] });

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

async function remove(brand: Brand): Promise<void> {
    const note = brand.products_count ? ` ${brand.products_count} products will no longer have a brand.` : '';

    if (await confirm.ask({ title: 'Delete brand', message: `Delete "${brand.name}"?${note}`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/brands/${brand.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Brands" />
    <PageHeader title="Brands" description="Manufacturers and labels your products belong to.">
        <template #actions>
            <AppButton v-if="can('brands.create')" icon="plus" href="/admin/brands/create">New brand</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <input v-model="filters.search" type="search" placeholder="Search brands…" class="form-control lg:col-span-2" aria-label="Search brands" />
            <FormSelect
                v-model="filters.status"
                :options="[
                    { value: '', label: 'Any status' },
                    { value: '1', label: 'Active' },
                    { value: '0', label: 'Inactive' },
                ]"
                aria-label="Filter by status"
            />
            <FormSelect
                v-model="filters.sort"
                :options="[
                    { value: '', label: 'Name A → Z' },
                    { value: '-name', label: 'Name Z → A' },
                    { value: '-products_count', label: 'Most products' },
                    { value: '-created_at', label: 'Newest' },
                ]"
                aria-label="Sort brands"
            />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Brand</th>
                        <th class="table-th">Website</th>
                        <th class="table-th">Products</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="5" :empty="brands.data.length === 0" :empty-text="hasFilters ? 'No brands match these filters.' : 'No brands yet.'" />
                    <tr v-for="brand in brands.data" :key="brand.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <div class="flex items-center gap-3">
                                <img v-if="brand.logo_url" :src="brand.logo_url" alt="" class="size-10 shrink-0 rounded-md border border-slate-200 object-contain p-1" loading="lazy" />
                                <div v-else class="flex size-10 shrink-0 items-center justify-center rounded-md bg-slate-100 text-xs font-semibold text-slate-500" aria-hidden="true">
                                    {{ brand.name.slice(0, 2).toUpperCase() }}
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900">{{ brand.name }}</p>
                                    <p class="truncate text-xs text-slate-500">/{{ brand.slug }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="table-td">
                            <a v-if="brand.website_url" :href="brand.website_url" target="_blank" rel="noopener noreferrer" class="text-indigo-600 hover:underline">{{ brand.website_url.replace(/^https?:\/\//, '') }}</a>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="table-td">{{ brand.products_count ?? 0 }}</td>
                        <td class="table-td">
                            <AppBadge :color="brand.status ? 'green' : 'gray'">{{ brand.status ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('brands.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/brands/${brand.id}/edit`">Edit</AppButton>
                                <AppButton v-if="can('brands.delete')" variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(brand)">Delete</AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="brands.meta" @change="goTo" />
    </div>
</template>
