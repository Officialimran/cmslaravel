<script setup lang="ts">
import { computed, ref } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import { formatMoney } from '@admin/lib/format';
import { previewPrice } from '@admin/lib/pricing';
import type { DiscountType, ProductVariationDraft } from '@admin/types';

/**
 * Repeatable variation rows: color (picker + name), size, SKU, quantity and price, nothing else.
 * Rows can be added one at a time or generated for several colors × sizes at once. The selling
 * price column previews the product-level discount; the server recalculates it.
 */
const props = defineProps<{
    sizes: string[];
    skuPrefix: string;
    currency: string;
    discountType: DiscountType | '' | null;
    discountValue: string | number | null;
    discountActive: boolean;
    errors: Record<string, string | undefined>;
    max: number;
}>();

const rows = defineModel<ProductVariationDraft[]>({ default: () => [] });

const PRESET_COLORS: { name: string; code: string }[] = [
    { name: 'Black', code: '#111827' },
    { name: 'White', code: '#f9fafb' },
    { name: 'Red', code: '#dc2626' },
    { name: 'Blue', code: '#2563eb' },
    { name: 'Navy', code: '#1e3a8a' },
    { name: 'Green', code: '#16a34a' },
    { name: 'Yellow', code: '#eab308' },
    { name: 'Pink', code: '#ec4899' },
    { name: 'Grey', code: '#6b7280' },
    { name: 'Beige', code: '#e7d8b8' },
];

const datalistId = `sizes-${crypto.randomUUID()}`;
const showGenerator = ref(false);
const generator = ref({ colors: [] as { name: string; code: string }[], sizes: [] as string[], customColor: { name: '', code: '#000000' }, customSize: '', quantity: 0, price: '' as string | number });

const totalQuantity = computed(() => rows.value.reduce((sum, row) => sum + (Number(row.quantity) || 0), 0));

/** Keys ("red|m") that appear more than once, highlighted before the server rejects them. */
const duplicateKeys = computed(() => {
    const counts = new Map<string, number>();

    for (const row of rows.value) {
        const key = comboKey(row.color_name, row.size);
        counts.set(key, (counts.get(key) ?? 0) + 1);
    }

    return new Set([...counts].filter(([key, count]) => count > 1 && key !== '|').map(([key]) => key));
});

function comboKey(color: string, size: string): string {
    return `${color.trim().toLowerCase()}|${size.trim().toLowerCase()}`;
}

function makeSku(color: string, size: string): string {
    const part = (value: string): string => value.trim().toUpperCase().replace(/[^A-Z0-9]+/g, '');
    const prefix = part(props.skuPrefix) || 'SKU';

    return [prefix, part(color), part(size)].filter(Boolean).join('-');
}

function newRow(overrides: Partial<ProductVariationDraft> = {}): ProductVariationDraft {
    const last = rows.value.at(-1);

    return {
        uid: crypto.randomUUID(),
        id: null,
        color_name: '',
        color_code: '#000000',
        size: '',
        sku: '',
        quantity: 0,
        price: last?.price ?? '',
        ...overrides,
    };
}

function addRow(): void {
    if (rows.value.length < props.max) {
        rows.value = [...rows.value, newRow()];
    }
}

function duplicateRow(row: ProductVariationDraft): void {
    if (rows.value.length < props.max) {
        const index = rows.value.indexOf(row);
        const copy = newRow({ color_name: row.color_name, color_code: row.color_code, size: '', quantity: row.quantity, price: row.price });
        rows.value = [...rows.value.slice(0, index + 1), copy, ...rows.value.slice(index + 1)];
    }
}

function removeRow(uid: string): void {
    rows.value = rows.value.filter((row) => row.uid !== uid);
}

function fillSku(row: ProductVariationDraft): void {
    if (row.sku.trim() === '' && row.color_name.trim() !== '' && row.size.trim() !== '') {
        row.sku = makeSku(row.color_name, row.size);
    }
}

function pickPreset(row: ProductVariationDraft, event: Event): void {
    const preset = PRESET_COLORS.find((color) => color.name === (event.target as HTMLSelectElement).value);

    if (preset) {
        row.color_name = preset.name;
        row.color_code = preset.code;
        fillSku(row);
    }

    (event.target as HTMLSelectElement).value = '';
}

function toggleGeneratorColor(color: { name: string; code: string }): void {
    const colors = generator.value.colors;
    generator.value.colors = colors.some((picked) => picked.name === color.name) ? colors.filter((picked) => picked.name !== color.name) : [...colors, color];
}

function toggleGeneratorSize(size: string): void {
    const sizes = generator.value.sizes;
    generator.value.sizes = sizes.includes(size) ? sizes.filter((picked) => picked !== size) : [...sizes, size];
}

function addCustomColor(): void {
    const { name, code } = generator.value.customColor;

    if (name.trim() !== '' && !generator.value.colors.some((color) => color.name.toLowerCase() === name.trim().toLowerCase())) {
        generator.value.colors = [...generator.value.colors, { name: name.trim(), code }];
    }

    generator.value.customColor = { name: '', code: '#000000' };
}

function addCustomSize(): void {
    const size = generator.value.customSize.trim();

    if (size !== '' && !generator.value.sizes.includes(size)) {
        generator.value.sizes = [...generator.value.sizes, size];
    }

    generator.value.customSize = '';
}

/** Add one row per color × size combination that is not listed yet. */
function generate(): void {
    const existing = new Set(rows.value.map((row) => comboKey(row.color_name, row.size)));
    const created: ProductVariationDraft[] = [];

    for (const color of generator.value.colors) {
        for (const size of generator.value.sizes) {
            if (!existing.has(comboKey(color.name, size)) && rows.value.length + created.length < props.max) {
                created.push(
                    newRow({
                        color_name: color.name,
                        color_code: color.code,
                        size,
                        sku: makeSku(color.name, size),
                        quantity: generator.value.quantity,
                        price: generator.value.price,
                    }),
                );
            }
        }
    }

    rows.value = [...rows.value, ...created];
    showGenerator.value = false;
    generator.value.colors = [];
    generator.value.sizes = [];
}

function sellingPrice(row: ProductVariationDraft): string {
    if (row.price === '' || row.price === null) {
        return '—';
    }

    return formatMoney(previewPrice(row.price, props.discountActive ? props.discountType : null, props.discountValue).final, props.currency);
}

const error = (index: number, field: string): string | undefined => props.errors[`variations.${index}.${field}`];
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-600">
                <span class="font-medium text-slate-900">{{ rows.length }}</span> {{ rows.length === 1 ? 'variation' : 'variations' }} ·
                <span class="font-medium text-slate-900">{{ totalQuantity }}</span> units in stock
            </p>
            <div class="flex gap-2">
                <AppButton variant="secondary" size="sm" icon="sparkles" @click="showGenerator = !showGenerator">Generate combinations</AppButton>
                <AppButton size="sm" icon="plus" :disabled="rows.length >= max" @click="addRow">Add variation</AppButton>
            </div>
        </div>

        <div v-if="showGenerator" class="space-y-4 rounded-lg border border-indigo-200 bg-indigo-50/50 p-4">
            <div>
                <p class="form-label">Colors</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="color in [...PRESET_COLORS, ...generator.colors.filter((c) => !PRESET_COLORS.some((p) => p.name === c.name))]"
                        :key="color.name"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium"
                        :class="generator.colors.some((c) => c.name === color.name) ? 'border-indigo-500 bg-white text-indigo-700 ring-1 ring-indigo-500' : 'border-slate-300 bg-white text-slate-600'"
                        @click="toggleGeneratorColor(color)"
                    >
                        <span class="size-3 rounded-full border border-slate-300" :style="{ backgroundColor: color.code }" />
                        {{ color.name }}
                    </button>
                </div>
                <div class="mt-2 flex max-w-sm gap-2">
                    <input v-model="generator.customColor.code" type="color" class="h-9 w-10 shrink-0 cursor-pointer rounded border border-slate-300 bg-white p-0.5" aria-label="Custom color" />
                    <input v-model="generator.customColor.name" type="text" class="form-control" placeholder="Custom color name" @keydown.enter.prevent="addCustomColor" />
                    <AppButton variant="secondary" size="sm" @click="addCustomColor">Add</AppButton>
                </div>
            </div>
            <div>
                <p class="form-label">Sizes</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="size in [...sizes, ...generator.sizes.filter((s) => !sizes.includes(s))]"
                        :key="size"
                        type="button"
                        class="rounded-md border px-3 py-1 text-xs font-medium"
                        :class="generator.sizes.includes(size) ? 'border-indigo-500 bg-white text-indigo-700 ring-1 ring-indigo-500' : 'border-slate-300 bg-white text-slate-600'"
                        @click="toggleGeneratorSize(size)"
                    >
                        {{ size }}
                    </button>
                </div>
                <div class="mt-2 flex max-w-sm gap-2">
                    <input v-model="generator.customSize" type="text" class="form-control" placeholder="Custom size (e.g. 42, Free Size)" @keydown.enter.prevent="addCustomSize" />
                    <AppButton variant="secondary" size="sm" @click="addCustomSize">Add</AppButton>
                </div>
            </div>
            <div class="grid max-w-md grid-cols-2 gap-3">
                <label class="text-sm">
                    <span class="form-label">Quantity each</span>
                    <input v-model.number="generator.quantity" type="number" min="0" class="form-control" />
                </label>
                <label class="text-sm">
                    <span class="form-label">Price each</span>
                    <input v-model="generator.price" type="number" min="0" step="0.01" class="form-control" />
                </label>
            </div>
            <div class="flex items-center gap-3">
                <AppButton size="sm" :disabled="generator.colors.length === 0 || generator.sizes.length === 0" @click="generate">
                    Add {{ generator.colors.length * generator.sizes.length }} combinations
                </AppButton>
                <span class="text-xs text-slate-500">Combinations already listed are skipped.</span>
            </div>
        </div>

        <p v-if="errors.variations" class="form-error">{{ errors.variations }}</p>

        <div v-if="rows.length === 0" class="rounded-lg border border-dashed border-slate-300 p-8 text-center">
            <p class="text-sm font-medium text-slate-700">No variations yet</p>
            <p class="mt-1 text-xs text-slate-500">Add a variation for every color and size you sell. Each one has its own SKU, stock and price.</p>
        </div>

        <div v-else class="overflow-x-auto rounded-lg border border-slate-200">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th min-w-56">Color</th>
                        <th class="table-th min-w-28">Size</th>
                        <th class="table-th min-w-40">SKU</th>
                        <th class="table-th w-28">Quantity</th>
                        <th class="table-th w-32">Price</th>
                        <th class="table-th w-28 text-right">Sells at</th>
                        <th class="table-th w-20"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    <tr v-for="(row, index) in rows" :key="row.uid" :class="{ 'bg-rose-50/60': duplicateKeys.has(comboKey(row.color_name, row.size)) }">
                        <td class="px-3 py-2 align-top">
                            <div class="flex gap-1.5">
                                <input
                                    v-model="row.color_code"
                                    type="color"
                                    class="h-9 w-10 shrink-0 cursor-pointer rounded border border-slate-300 bg-white p-0.5"
                                    :aria-label="`Variation ${index + 1} color`"
                                />
                                <input
                                    v-model="row.color_name"
                                    type="text"
                                    class="form-control"
                                    :class="{ 'form-control-error': error(index, 'color_name') || error(index, 'color_code') }"
                                    placeholder="Color name"
                                    :aria-label="`Variation ${index + 1} color name`"
                                    @blur="fillSku(row)"
                                />
                                <select class="form-control w-9 shrink-0 px-1" :aria-label="`Variation ${index + 1} color preset`" @change="pickPreset(row, $event)">
                                    <option value="">▾</option>
                                    <option v-for="color in PRESET_COLORS" :key="color.name" :value="color.name">{{ color.name }}</option>
                                </select>
                            </div>
                            <p v-if="error(index, 'color_name') || error(index, 'color_code')" class="form-error">{{ error(index, 'color_name') ?? error(index, 'color_code') }}</p>
                        </td>
                        <td class="px-3 py-2 align-top">
                            <input
                                v-model="row.size"
                                type="text"
                                :list="datalistId"
                                class="form-control"
                                :class="{ 'form-control-error': error(index, 'size') }"
                                placeholder="Size"
                                :aria-label="`Variation ${index + 1} size`"
                                @blur="fillSku(row)"
                            />
                            <p v-if="error(index, 'size')" class="form-error">{{ error(index, 'size') }}</p>
                            <p v-else-if="duplicateKeys.has(comboKey(row.color_name, row.size))" class="form-error">Duplicate color and size.</p>
                        </td>
                        <td class="px-3 py-2 align-top">
                            <input v-model="row.sku" type="text" class="form-control font-mono text-xs" :class="{ 'form-control-error': error(index, 'sku') }" placeholder="Auto from color & size" :aria-label="`Variation ${index + 1} SKU`" />
                            <p v-if="error(index, 'sku')" class="form-error">{{ error(index, 'sku') }}</p>
                        </td>
                        <td class="px-3 py-2 align-top">
                            <input v-model="row.quantity" type="number" min="0" step="1" class="form-control" :class="{ 'form-control-error': error(index, 'quantity') }" :aria-label="`Variation ${index + 1} quantity`" />
                            <p v-if="error(index, 'quantity')" class="form-error">{{ error(index, 'quantity') }}</p>
                        </td>
                        <td class="px-3 py-2 align-top">
                            <input v-model="row.price" type="number" min="0" step="0.01" class="form-control" :class="{ 'form-control-error': error(index, 'price') }" :aria-label="`Variation ${index + 1} price`" />
                            <p v-if="error(index, 'price')" class="form-error">{{ error(index, 'price') }}</p>
                        </td>
                        <td class="px-3 py-2 pt-4 text-right align-top whitespace-nowrap">
                            <span :class="discountActive && discountType ? 'font-medium text-emerald-700' : 'text-slate-600'">{{ sellingPrice(row) }}</span>
                        </td>
                        <td class="px-3 py-2 align-top">
                            <div class="flex justify-end gap-0.5">
                                <AppButton variant="ghost" size="sm" icon="copy" :aria-label="`Duplicate variation ${index + 1}`" title="Duplicate" @click="duplicateRow(row)" />
                                <AppButton variant="ghost" size="sm" icon="trash" class="text-rose-600" :aria-label="`Remove variation ${index + 1}`" title="Remove" @click="removeRow(row.uid)" />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <datalist :id="datalistId">
                <option v-for="size in sizes" :key="size" :value="size" />
            </datalist>
        </div>
        <p v-if="rows.length" class="text-xs text-slate-500">
            Type any size or pick a suggestion. SKUs fill in from the product SKU, color and size when left blank.
            <template v-if="discountType && discountValue"> “Sells at” applies the product discount{{ discountActive ? '' : ' (not active right now)' }}.</template>
        </p>
    </div>
</template>
