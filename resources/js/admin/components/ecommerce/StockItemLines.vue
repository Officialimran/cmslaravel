<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import { apiRequest } from '@admin/lib/api';
import type { StockItemOption, StockLine } from '@admin/types';

/**
 * Line items for a stock entry or transfer: search sellable items (simple products that track
 * stock, or single variations), then enter a quantity per line. Shows the stock currently held
 * in the selected warehouse and what it will become. The server re-checks everything.
 */

const props = withDefaults(
    defineProps<{
        warehouseId: number | string | null;
        /** in = add, out = remove, count = set to the counted quantity, transfer = move out. */
        mode: 'in' | 'out' | 'count' | 'transfer';
        errors?: Record<string, string | undefined>;
        max?: number;
    }>(),
    { errors: () => ({}), max: 200 },
);

const lines = defineModel<StockLine[]>({ default: () => [] });
const query = ref('');
const results = ref<StockItemOption[]>([]);
const loading = ref(false);
const open = ref(false);
let timer: number | undefined;

const quantityLabel = computed(() => ({ in: 'Add', out: 'Remove', count: 'Counted', transfer: 'Move' })[props.mode]);

watch(query, (value) => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => search(value), 250);
});

// Stock "available" is per warehouse: refresh every line when the warehouse changes.
watch(
    () => props.warehouseId,
    () => {
        results.value = [];
        void refreshAvailability();
    },
);

onBeforeUnmount(() => window.clearTimeout(timer));

async function fetchItems(q: string): Promise<StockItemOption[]> {
    const response = await apiRequest<{ data: StockItemOption[] }>('get', '/admin/inventory/items', { params: { q, warehouse_id: props.warehouseId || undefined } });

    return response.data;
}

async function search(value: string): Promise<void> {
    loading.value = true;

    try {
        const picked = new Set(lines.value.map((line) => line.item.key));
        results.value = (await fetchItems(value)).filter((item) => !picked.has(item.key));
        open.value = true;
    } catch {
        results.value = [];
    } finally {
        loading.value = false;
    }
}

async function refreshAvailability(): Promise<void> {
    const current = lines.value;

    if (current.length === 0) {
        return;
    }

    try {
        const fresh = await Promise.all(current.map((line) => fetchItems(line.item.sku ?? line.item.product_name)));
        const byKey = new Map(fresh.flat().map((item) => [item.key, item]));
        lines.value = lines.value.map((line) => ({ ...line, item: byKey.get(line.item.key) ?? { ...line.item, available: null } }));
    } catch {
        lines.value = lines.value.map((line) => ({ ...line, item: { ...line.item, available: null } }));
    }
}

function pick(item: StockItemOption): void {
    if (lines.value.length < props.max) {
        lines.value = [...lines.value, { item, quantity: props.mode === 'count' ? (item.available ?? 0) : 1 }];
    }

    query.value = '';
    open.value = false;
}

/** Close after a short delay so a click on a result still registers. */
function closeSoon(): void {
    window.setTimeout(() => (open.value = false), 150);
}

function remove(index: number): void {
    lines.value = lines.value.filter((_, position) => position !== index);
}

/** Stock in the selected warehouse after this line is applied, for the preview column. */
function after(line: StockLine): number | null {
    const available = line.item.available;
    const quantity = Number(line.quantity) || 0;

    if (available === null) {
        return null;
    }

    return { in: available + quantity, out: available - quantity, count: quantity, transfer: available - quantity }[props.mode];
}

function lineError(index: number): string | undefined {
    return props.errors[`items.${index}.quantity`] ?? props.errors[`items.${index}.product_variation_id`] ?? props.errors[`items.${index}.product_id`];
}
</script>

<template>
    <div>
        <div class="relative">
            <AppIcon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
            <input
                v-model="query"
                type="search"
                class="form-control pl-9"
                placeholder="Search products or variations by name or SKU…"
                aria-label="Search items to add"
                :disabled="lines.length >= max"
                @focus="search(query)"
                @keydown.esc="open = false"
                @blur="closeSoon"
            />
            <div v-if="open" class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                <p v-if="loading" class="px-3 py-2 text-sm text-slate-500">Searching…</p>
                <p v-else-if="results.length === 0" class="px-3 py-2 text-sm text-slate-500">No stock-tracked items found.</p>
                <button v-for="item in results" :key="item.key" type="button" class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-slate-50" @click="pick(item)">
                    <img v-if="item.image_url" :src="item.image_url" alt="" class="size-8 shrink-0 rounded object-cover" />
                    <span v-else class="size-8 shrink-0 rounded bg-slate-100" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm text-slate-900">{{ item.product_name }}</span>
                        <span class="flex items-center gap-1.5 text-xs text-slate-500">
                            <span v-if="item.color_code" class="size-2.5 rounded-full border border-slate-300" :style="{ backgroundColor: item.color_code }" />
                            <span v-if="item.variation_label">{{ item.variation_label }} ·</span>
                            {{ item.sku ?? 'No SKU' }}
                        </span>
                    </span>
                    <span class="shrink-0 text-right text-xs text-slate-500">
                        <template v-if="item.available !== null">{{ item.available }} here<br /></template>
                        {{ item.total }} total
                    </span>
                </button>
            </div>
        </div>

        <div v-if="lines.length" class="mt-4 overflow-x-auto rounded-lg border border-slate-200">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Item</th>
                        <th class="table-th text-right">In warehouse</th>
                        <th class="table-th w-36">{{ quantityLabel }}</th>
                        <th class="table-th text-right">After</th>
                        <th class="table-th"><span class="sr-only">Remove</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(line, index) in lines" :key="line.item.key" class="align-top">
                        <td class="table-td">
                            <p class="font-medium text-slate-900">{{ line.item.product_name }}</p>
                            <p class="flex items-center gap-1.5 text-xs text-slate-500">
                                <span v-if="line.item.color_code" class="size-2.5 rounded-full border border-slate-300" :style="{ backgroundColor: line.item.color_code }" />
                                <span v-if="line.item.variation_label">{{ line.item.variation_label }} ·</span>
                                {{ line.item.sku ?? 'No SKU' }}
                            </p>
                            <p v-if="lineError(index)" class="form-error">{{ lineError(index) }}</p>
                        </td>
                        <td class="table-td text-right tabular-nums">{{ line.item.available ?? '—' }}</td>
                        <td class="table-td">
                            <input
                                v-model.number="line.quantity"
                                type="number"
                                :min="mode === 'count' ? 0 : 1"
                                step="1"
                                class="form-control"
                                :class="{ 'form-control-error': lineError(index) }"
                                :aria-label="`${quantityLabel} quantity for ${line.item.product_name}`"
                            />
                        </td>
                        <td class="table-td text-right tabular-nums" :class="(after(line) ?? 0) < 0 ? 'font-semibold text-rose-600' : 'text-slate-700'">
                            {{ after(line) ?? '—' }}
                        </td>
                        <td class="table-td text-right">
                            <button type="button" class="text-slate-400 hover:text-rose-600" :aria-label="`Remove ${line.item.product_name}`" @click="remove(index)">
                                <AppIcon name="x" class="size-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-else class="mt-4 rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">Search above to add items.</p>
        <p v-if="errors.items" class="form-error">{{ errors.items }}</p>
    </div>
</template>
