<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatMoney } from '@admin/lib/format';
import type { CategoryTreeOption, InventoryItem, InventorySummary, ManualStockMovementType, Paginated, StockReasons, StockState, WarehouseOption } from '@admin/types';

const props = defineProps<{
    items: Paginated<InventoryItem>;
    filters: Record<string, string> | unknown[];
    summary: InventorySummary;
    warehouses: WarehouseOption[];
    categories: CategoryTreeOption[];
    brands: { id: number; name: string }[];
    reasons: StockReasons;
    currency: string;
}>();

const { can } = usePermissions();
const { filters, goTo } = useFilters({ search: '', warehouse_id: '', category_id: '', brand_id: '', stock: '' }, props.filters, {
    only: ['items', 'filters', 'summary'],
});

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

/** Warehouse columns: the filtered one, else every active warehouse plus inactive ones holding stock. */
const columns = computed(() => {
    if (filters.warehouse_id) {
        return props.warehouses.filter((warehouse) => String(warehouse.id) === filters.warehouse_id);
    }

    return props.warehouses.filter((warehouse) => warehouse.status === 1 || props.items.data.some((item) => (item.warehouses[warehouse.id] ?? 0) > 0));
});

const exportUrl = computed(() => {
    const query = new URLSearchParams(Object.entries(filters).filter(([, value]) => value !== '') as [string, string][]).toString();

    return `/admin/inventory/export${query ? `?${query}` : ''}`;
});

/** A full page load, not an Inertia visit: the response is a CSV download. */
function downloadExport(): void {
    window.location.href = exportUrl.value;
}

const stockBadge: Record<StockState, { color: 'green' | 'amber' | 'red'; label: string }> = {
    in: { color: 'green', label: 'In stock' },
    low: { color: 'amber', label: 'Low stock' },
    out: { color: 'red', label: 'Out of stock' },
};

function quickFilter(stock: string): void {
    filters.stock = filters.stock === stock ? '' : stock;
}

function historyUrl(item: InventoryItem): string {
    return item.product_variation_id ? `/admin/stock-movements?product_variation_id=${item.product_variation_id}` : `/admin/stock-movements?product_id=${item.product_id}`;
}

/* --- Quick adjust ------------------------------------------------------------------------- */

const adjusting = ref<InventoryItem | null>(null);
const adjustOpen = ref(false);
const activeWarehouses = computed(() => props.warehouses.filter((warehouse) => warehouse.status === 1));

const adjustForm = useForm({
    type: 'stock_in' as ManualStockMovementType,
    warehouse_id: '' as number | string,
    quantity: 1 as number | string,
    reason: '',
    reference: '',
    note: '',
});

const adjustTypes: { value: ManualStockMovementType; label: string }[] = [
    { value: 'stock_in', label: 'Stock in (add)' },
    { value: 'stock_out', label: 'Stock out (remove)' },
    { value: 'adjustment', label: 'Stock count (set to)' },
];

const heldInSelected = computed(() => (adjusting.value && adjustForm.warehouse_id ? (adjusting.value.warehouses[adjustForm.warehouse_id] ?? 0) : 0));

const resultingQuantity = computed(() => {
    const quantity = Number(adjustForm.quantity) || 0;

    return { stock_in: heldInSelected.value + quantity, stock_out: heldInSelected.value - quantity, adjustment: quantity }[adjustForm.type];
});

const adjustError = computed(() => {
    const errors = adjustForm.errors as Record<string, string | undefined>;

    return errors['items.0.quantity'] ?? errors['items.0.product_variation_id'] ?? errors['items.0.product_id'] ?? errors.items;
});

function openAdjust(item: InventoryItem): void {
    adjusting.value = item;
    adjustForm.reset();
    adjustForm.clearErrors();
    adjustForm.warehouse_id = filters.warehouse_id ? Number(filters.warehouse_id) : (activeWarehouses.value.find((warehouse) => warehouse.is_default)?.id ?? activeWarehouses.value[0]?.id ?? '');
    adjustForm.reason = props.reasons.stock_in[0] ?? '';
    adjustOpen.value = true;
}

function changeType(type: ManualStockMovementType | undefined): void {
    if (!type) {
        return;
    }

    adjustForm.type = type;
    adjustForm.reason = props.reasons[type][0] ?? '';
    adjustForm.quantity = type === 'adjustment' ? heldInSelected.value : 1;
}

function submitAdjust(): void {
    const item = adjusting.value;

    if (!item) {
        return;
    }

    adjustForm
        .transform((data) => ({
            type: data.type,
            warehouse_id: data.warehouse_id,
            reason: data.reason,
            reference: data.reference,
            note: data.note,
            items: [{ product_id: item.product_id, product_variation_id: item.product_variation_id, quantity: data.quantity }],
            stay: true,
        }))
        .post('/admin/stock-movements', {
            preserveScroll: true,
            onSuccess: () => (adjustOpen.value = false),
        });
}
</script>

<template>
    <Head title="Stock levels" />
    <PageHeader title="Stock levels" description="Stock of every product and variation, per warehouse.">
        <template #actions>
            <AppButton variant="secondary" icon="download" @click="downloadExport">Export CSV</AppButton>
            <AppButton v-if="can('inventory.adjust')" icon="plus" href="/admin/stock-movements/create">Stock entry</AppButton>
        </template>
    </PageHeader>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <button type="button" class="card p-4 text-left transition hover:ring-2 hover:ring-indigo-200" :class="{ 'ring-2 ring-indigo-300': filters.stock === '' }" @click="filters.stock = ''">
            <p class="text-xs font-medium text-slate-500">Items tracked</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ summary.items.toLocaleString() }}</p>
        </button>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Units in stock</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ summary.units.toLocaleString() }}</p>
        </div>
        <button type="button" class="card p-4 text-left transition hover:ring-2 hover:ring-amber-200" :class="{ 'ring-2 ring-amber-300': filters.stock === 'low' }" @click="quickFilter('low')">
            <p class="text-xs font-medium text-slate-500">Low stock</p>
            <p class="mt-1 text-2xl font-semibold text-amber-600">{{ summary.low_stock }}</p>
        </button>
        <button type="button" class="card p-4 text-left transition hover:ring-2 hover:ring-rose-200" :class="{ 'ring-2 ring-rose-300': filters.stock === 'out' }" @click="quickFilter('out')">
            <p class="text-xs font-medium text-slate-500">Out of stock</p>
            <p class="mt-1 text-2xl font-semibold text-rose-600">{{ summary.out_of_stock }}</p>
        </button>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Stock value (cost)</p>
            <p class="mt-1 truncate text-xl font-semibold text-slate-900">{{ formatMoney(summary.cost_value, currency) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Stock value (retail)</p>
            <p class="mt-1 truncate text-xl font-semibold text-slate-900">{{ formatMoney(summary.retail_value, currency) }}</p>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-5">
            <input v-model="filters.search" type="search" placeholder="Search name or SKU…" class="form-control" aria-label="Search items" />
            <FormSelect
                v-model="filters.warehouse_id"
                :options="[{ value: '', label: 'All warehouses' }, ...warehouses.map((w) => ({ value: String(w.id), label: w.status ? w.name : `${w.name} (inactive)` }))]"
                aria-label="Filter by warehouse"
            />
            <FormSelect
                v-model="filters.category_id"
                :options="[{ value: '', label: 'Any category' }, ...categories.map((c) => ({ value: String(c.id), label: `${'— '.repeat(c.depth)}${c.name}` }))]"
                aria-label="Filter by category"
            />
            <FormSelect v-model="filters.brand_id" :options="[{ value: '', label: 'Any brand' }, ...brands.map((b) => ({ value: String(b.id), label: b.name }))]" aria-label="Filter by brand" />
            <FormSelect
                v-model="filters.stock"
                :options="[
                    { value: '', label: 'Any stock level' },
                    { value: 'in', label: 'In stock' },
                    { value: 'alerts', label: 'Low or out of stock' },
                    { value: 'low', label: 'Low stock' },
                    { value: 'out', label: 'Out of stock' },
                ]"
                aria-label="Filter by stock level"
            />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Item</th>
                        <th v-for="warehouse in columns" :key="warehouse.id" class="table-th text-right whitespace-nowrap" :title="warehouse.name">{{ warehouse.code }}</th>
                        <th class="table-th text-right">{{ filters.warehouse_id ? 'All warehouses' : 'Total' }}</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="columns.length + 4" :empty="items.data.length === 0" :empty-text="hasFilters ? 'No items match these filters.' : 'No stock-tracked items yet.'" />
                    <tr v-for="item in items.data" :key="item.key" class="hover:bg-slate-50">
                        <td class="table-td">
                            <div class="flex items-center gap-3">
                                <img v-if="item.image_url" :src="item.image_url" alt="" class="size-10 shrink-0 rounded-md object-cover" loading="lazy" />
                                <div v-else class="size-10 shrink-0 rounded-md bg-slate-100" aria-hidden="true" />
                                <div class="min-w-0">
                                    <Link :href="`/admin/products/${item.product_id}/edit`" class="block truncate font-medium text-slate-900 hover:text-indigo-600">{{ item.product_name }}</Link>
                                    <p class="flex items-center gap-1.5 text-xs text-slate-500">
                                        <span v-if="item.color_code" class="size-2.5 rounded-full border border-slate-300" :style="{ backgroundColor: item.color_code }" />
                                        <span v-if="item.variation_label">{{ item.variation_label }} ·</span>
                                        {{ item.sku ?? 'No SKU' }}
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td v-for="warehouse in columns" :key="warehouse.id" class="table-td text-right tabular-nums" :class="(item.warehouses[warehouse.id] ?? 0) === 0 ? 'text-slate-400' : 'text-slate-700'">
                            {{ item.warehouses[warehouse.id] ?? 0 }}
                        </td>
                        <td class="table-td text-right font-semibold tabular-nums">{{ item.quantity }}</td>
                        <td class="table-td">
                            <AppBadge :color="stockBadge[item.stock_state].color">{{ stockBadge[item.stock_state].label }}</AppBadge>
                            <p v-if="item.stock_state !== 'out'" class="mt-0.5 text-xs text-slate-400">Alert at {{ item.low_stock_threshold }}</p>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('inventory.adjust')" variant="ghost" size="sm" icon="pencil" @click="openAdjust(item)">Adjust</AppButton>
                                <AppButton variant="ghost" size="sm" icon="list" :href="historyUrl(item)">History</AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="items.meta" @change="goTo" />
    </div>

    <AppModal v-model:open="adjustOpen" title="Adjust stock">
        <form v-if="adjusting" class="space-y-4" novalidate @submit.prevent="submitAdjust">
            <div class="rounded-lg bg-slate-50 p-3 text-sm">
                <p class="font-medium text-slate-900">{{ adjusting.product_name }}</p>
                <p class="text-xs text-slate-500">
                    <template v-if="adjusting.variation_label">{{ adjusting.variation_label }} · </template>{{ adjusting.sku ?? 'No SKU' }} · {{ adjusting.quantity }} in all warehouses
                </p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <FormSelect
                    v-model="adjustForm.warehouse_id"
                    label="Warehouse"
                    :options="activeWarehouses.map((w) => ({ value: w.id, label: w.name }))"
                    :error="adjustForm.errors.warehouse_id"
                    required
                />
                <FormSelect :model-value="adjustForm.type" label="Action" :options="adjustTypes" :error="adjustForm.errors.type" @update:model-value="changeType" />
                <FormInput
                    v-model="adjustForm.quantity"
                    type="number"
                    :label="adjustForm.type === 'adjustment' ? 'Counted quantity' : 'Quantity'"
                    :error="adjustError"
                    :hint="`Held here: ${heldInSelected}. After: ${resultingQuantity}.`"
                    required
                />
                <FormSelect v-model="adjustForm.reason" label="Reason" :options="reasons[adjustForm.type].map((r) => ({ value: r, label: r }))" :error="adjustForm.errors.reason" required />
            </div>
            <FormInput v-model="adjustForm.reference" label="Reference" placeholder="PO number, ticket…" :error="adjustForm.errors.reference" />
            <FormTextarea v-model="adjustForm.note" label="Note" :rows="2" :error="adjustForm.errors.note" />

            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="adjustOpen = false">Cancel</AppButton>
                <AppButton type="submit" :loading="adjustForm.processing" :disabled="resultingQuantity < 0">Save</AppButton>
            </div>
        </form>
    </AppModal>
</template>
