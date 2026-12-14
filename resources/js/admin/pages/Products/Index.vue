<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatMoney } from '@admin/lib/format';
import { useConfirmStore } from '@admin/stores/confirm';
import type { CategoryTreeOption, Option, Paginated, Product, StockStatus } from '@admin/types';

const props = defineProps<{
    products: Paginated<Product>;
    filters: Record<string, string> | unknown[];
    categories: CategoryTreeOption[];
    brands: Option[];
    summary: { total: number; active: number; inactive: number; out_of_stock: number; low_stock: number; on_sale: number };
    currency: string;
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters(
    { search: '', status: '', type: '', category_id: '', brand_id: '', stock_status: '', is_featured: '', on_sale: '', sort: '' },
    props.filters,
    { only: ['products', 'filters'] },
);

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));
const selected = ref<number[]>([]);
const bulkAction = ref('');
const busy = ref(false);

// A new page of results clears the selection.
watch(
    () => props.products.data,
    () => (selected.value = []),
);

const allSelected = computed(() => props.products.data.length > 0 && props.products.data.every((product) => selected.value.includes(product.id)));

function toggleAll(): void {
    selected.value = allSelected.value ? [] : props.products.data.map((product) => product.id);
}

function resetFilters(): void {
    for (const key of Object.keys(filters) as (keyof typeof filters)[]) {
        filters[key] = '';
    }
}

/** Quick filter from a summary card. */
function quickFilter(values: Partial<Record<keyof typeof filters, string>>): void {
    resetFilters();
    Object.assign(filters, values);
}

const bulkOptions = computed(() => [
    { value: '', label: 'Bulk actions' },
    ...(can('products.update')
        ? [
              { value: 'activate', label: 'Set active' },
              { value: 'deactivate', label: 'Set inactive' },
              { value: 'feature', label: 'Mark featured' },
              { value: 'unfeature', label: 'Remove featured' },
          ]
        : []),
    ...(can('products.delete') ? [{ value: 'delete', label: 'Delete' }] : []),
]);

async function applyBulk(): Promise<void> {
    if (!bulkAction.value || selected.value.length === 0) {
        return;
    }

    const count = selected.value.length;

    if (bulkAction.value === 'delete' && !(await confirm.ask({ title: 'Delete products', message: `Delete ${count} selected ${count === 1 ? 'product' : 'products'}?`, confirmLabel: 'Delete' }))) {
        return;
    }

    busy.value = true;
    router.post(
        '/admin/products/bulk',
        { action: bulkAction.value, ids: selected.value },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                bulkAction.value = '';
            },
        },
    );
}

async function remove(product: Product): Promise<void> {
    if (await confirm.ask({ title: 'Delete product', message: `Delete "${product.name}"? Existing orders keep their details.`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/products/${product.id}`, { preserveScroll: true });
    }
}

const money = (value: string | number): string => formatMoney(value, props.currency);

const STOCK_LABELS: Record<StockStatus, { label: string; color: 'green' | 'red' | 'amber' }> = {
    in_stock: { label: 'In stock', color: 'green' },
    out_of_stock: { label: 'Out of stock', color: 'red' },
    on_backorder: { label: 'Backorder', color: 'amber' },
};

function isLowStock(product: Product): boolean {
    const threshold = product.low_stock_threshold ?? 5;

    return product.stock_status === 'in_stock' && product.manage_stock && (product.available_quantity ?? Infinity) <= threshold;
}
</script>

<template>
    <Head title="Products" />
    <PageHeader title="Products" description="Everything you sell, with prices, discounts and stock.">
        <template #actions>
            <AppButton v-if="can('products.create')" icon="plus" href="/admin/products/create">Add product</AppButton>
        </template>
    </PageHeader>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <button
            v-for="card in [
                { label: 'All products', value: summary.total, filter: {} },
                { label: 'Active', value: summary.active, filter: { status: '1' } },
                { label: 'Inactive', value: summary.inactive, filter: { status: '0' } },
                { label: 'On sale', value: summary.on_sale, filter: { on_sale: '1' } },
                { label: 'Low stock', value: summary.low_stock, filter: { stock_status: 'low_stock' } },
                { label: 'Out of stock', value: summary.out_of_stock, filter: { stock_status: 'out_of_stock' } },
            ]"
            :key="card.label"
            type="button"
            class="card p-4 text-left transition hover:ring-2 hover:ring-indigo-200"
            @click="quickFilter(card.filter)"
        >
            <p class="text-xs font-medium text-slate-500">{{ card.label }}</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ card.value }}</p>
        </button>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <input v-model="filters.search" type="search" placeholder="Search name, SKU or barcode…" class="form-control" aria-label="Search products" />
            <FormSelect
                v-model="filters.category_id"
                :options="[{ value: '', label: 'Any category' }, ...categories.map((c) => ({ value: String(c.id), label: `${'— '.repeat(c.depth)}${c.name}` }))]"
                aria-label="Filter by category"
            />
            <FormSelect v-model="filters.brand_id" :options="[{ value: '', label: 'Any brand' }, ...brands.map((b) => ({ value: String(b.id), label: b.name }))]" aria-label="Filter by brand" />
            <FormSelect
                v-model="filters.stock_status"
                :options="[
                    { value: '', label: 'Any stock status' },
                    { value: 'in_stock', label: 'In stock' },
                    { value: 'low_stock', label: 'Low stock' },
                    { value: 'out_of_stock', label: 'Out of stock' },
                    { value: 'on_backorder', label: 'On backorder' },
                ]"
                aria-label="Filter by stock"
            />
            <FormSelect
                v-model="filters.type"
                :options="[
                    { value: '', label: 'Any type' },
                    { value: 'simple', label: 'Simple' },
                    { value: 'variable', label: 'Variable' },
                ]"
                aria-label="Filter by type"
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
            <FormSelect
                v-model="filters.sort"
                :options="[
                    { value: '', label: 'Newest first' },
                    { value: 'id', label: 'Oldest first' },
                    { value: 'name', label: 'Name: A → Z' },
                    { value: '-name', label: 'Name: Z → A' },
                    { value: 'regular_price', label: 'Price: low → high' },
                    { value: '-regular_price', label: 'Price: high → low' },
                    { value: '-updated_at', label: 'Recently updated' },
                ]"
                aria-label="Sort products"
            />
            <AppButton variant="secondary" :disabled="!hasFilters" @click="resetFilters">Clear filters</AppButton>
        </div>

        <div v-if="selected.length && bulkOptions.length > 1" class="flex flex-wrap items-center gap-3 border-b border-slate-200 bg-indigo-50/60 px-4 py-2.5">
            <span class="text-sm font-medium text-indigo-900">{{ selected.length }} selected</span>
            <div class="w-48"><FormSelect v-model="bulkAction" :options="bulkOptions" aria-label="Bulk action" /></div>
            <AppButton size="sm" :disabled="!bulkAction" :loading="busy" @click="applyBulk">Apply</AppButton>
            <AppButton size="sm" variant="ghost" @click="selected = []">Clear selection</AppButton>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th w-10">
                            <input type="checkbox" class="rounded border-slate-300" :checked="allSelected" aria-label="Select all products on this page" @change="toggleAll" />
                        </th>
                        <th class="table-th">Product</th>
                        <th class="table-th">Price</th>
                        <th class="table-th">Stock</th>
                        <th class="table-th">Categories</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="7" :empty="products.data.length === 0" :empty-text="hasFilters ? 'No products match these filters.' : 'No products yet.'" />
                    <tr v-for="product in products.data" :key="product.id" class="hover:bg-slate-50" :class="{ 'bg-indigo-50/40': selected.includes(product.id) }">
                        <td class="table-td">
                            <input v-model="selected" type="checkbox" :value="product.id" class="rounded border-slate-300" :aria-label="`Select ${product.name}`" />
                        </td>
                        <td class="table-td max-w-sm">
                            <div class="flex items-center gap-3">
                                <img v-if="product.featured_image_url" :src="product.featured_image_url" alt="" class="size-11 shrink-0 rounded-md object-cover" loading="lazy" />
                                <div v-else class="flex size-11 shrink-0 items-center justify-center rounded-md bg-slate-100 text-xs font-semibold text-slate-400" aria-hidden="true">
                                    {{ product.name.slice(0, 2).toUpperCase() }}
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900">
                                        {{ product.name }}
                                        <span v-if="product.is_featured" class="ml-1 text-amber-500" title="Featured">★</span>
                                    </p>
                                    <p class="truncate text-xs text-slate-500">
                                        {{ product.sku ?? 'No SKU' }} ·
                                        {{ product.type === 'variable' ? `${product.variations_count ?? 0} variations` : 'Simple' }}
                                        <template v-if="product.brand"> · {{ product.brand.name }}</template>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="table-td whitespace-nowrap">
                            <template v-if="product.price_range">
                                <div class="font-medium text-slate-900">
                                    {{ money(product.price_range.min.final_price) }}<template v-if="product.price_range.min.final_price !== product.price_range.max.final_price"> – {{ money(product.price_range.max.final_price) }}</template>
                                </div>
                                <div v-if="product.active_discount" class="text-xs text-slate-400 line-through">
                                    {{ money(product.price_range.min.base_price) }}<template v-if="product.price_range.min.base_price !== product.price_range.max.base_price"> – {{ money(product.price_range.max.base_price) }}</template>
                                </div>
                                <AppBadge v-if="product.active_discount" color="green" class="mt-1">
                                    {{ product.active_discount.type === 'percentage' ? `${Number(product.active_discount.value)}% off` : `${money(product.active_discount.value)} off` }}
                                </AppBadge>
                            </template>
                            <span v-else class="text-slate-400">No variations</span>
                        </td>
                        <td class="table-td whitespace-nowrap">
                            <AppBadge :color="isLowStock(product) ? 'amber' : STOCK_LABELS[product.stock_status].color">
                                {{ isLowStock(product) ? 'Low stock' : STOCK_LABELS[product.stock_status].label }}
                            </AppBadge>
                            <p v-if="product.manage_stock" class="mt-1 text-xs text-slate-500">{{ product.available_quantity ?? 0 }} units</p>
                        </td>
                        <td class="table-td">
                            <div v-if="product.categories?.length" class="flex max-w-56 flex-wrap gap-1">
                                <AppBadge v-for="category in product.categories" :key="category.id">{{ category.name }}</AppBadge>
                            </div>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="table-td">
                            <AppBadge :color="product.status ? 'green' : 'gray'">{{ product.status ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('products.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/products/${product.id}/edit`">Edit</AppButton>
                                <AppButton v-if="can('products.delete')" variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(product)">Delete</AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="products.meta" @change="goTo" />
    </div>
</template>
