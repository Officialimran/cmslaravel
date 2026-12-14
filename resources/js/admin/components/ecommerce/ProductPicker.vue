<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import { apiRequest } from '@admin/lib/api';
import type { ProductSummary } from '@admin/types';

/** Search-as-you-type product selector (used for related products). */
const props = withDefaults(defineProps<{ label?: string; excludeId?: number | null; max?: number; error?: string }>(), { excludeId: null, max: 30 });

const selected = defineModel<ProductSummary[]>({ default: () => [] });
const query = ref('');
const results = ref<ProductSummary[]>([]);
const loading = ref(false);
const open = ref(false);
let timer: number | undefined;

watch(query, (value) => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => search(value), 250);
});

onBeforeUnmount(() => window.clearTimeout(timer));

async function search(value: string): Promise<void> {
    loading.value = true;

    try {
        const response = await apiRequest<{ data: ProductSummary[] }>('get', '/admin/products/search', { params: { q: value, exclude: props.excludeId } });
        results.value = response.data.filter((product) => !selected.value.some((picked) => picked.id === product.id));
        open.value = true;
    } catch {
        results.value = [];
    } finally {
        loading.value = false;
    }
}

function pick(product: ProductSummary): void {
    if (selected.value.length < props.max) {
        selected.value = [...selected.value, product];
    }

    query.value = '';
    open.value = false;
}

/** Close after a short delay so a click on a result still registers. */
function closeSoon(): void {
    window.setTimeout(() => (open.value = false), 150);
}

function remove(id: number): void {
    selected.value = selected.value.filter((product) => product.id !== id);
}
</script>

<template>
    <div>
        <label v-if="label" class="form-label">{{ label }}</label>
        <div class="relative">
            <AppIcon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
            <input
                v-model="query"
                type="search"
                class="form-control pl-9"
                placeholder="Search products by name or SKU…"
                aria-label="Search products"
                @focus="search(query)"
                @keydown.esc="open = false"
                @blur="closeSoon"
            />
            <div v-if="open" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                <p v-if="loading" class="px-3 py-2 text-sm text-slate-500">Searching…</p>
                <p v-else-if="results.length === 0" class="px-3 py-2 text-sm text-slate-500">No products found.</p>
                <button v-for="product in results" :key="product.id" type="button" class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-slate-50" @click="pick(product)">
                    <img v-if="product.featured_image_url" :src="product.featured_image_url" alt="" class="size-8 rounded object-cover" />
                    <span v-else class="size-8 rounded bg-slate-100" />
                    <span class="min-w-0">
                        <span class="block truncate text-sm text-slate-900">{{ product.name }}</span>
                        <span v-if="product.sku" class="block text-xs text-slate-500">{{ product.sku }}</span>
                    </span>
                </button>
            </div>
        </div>
        <ul v-if="selected.length" class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200">
            <li v-for="product in selected" :key="product.id" class="flex items-center gap-3 px-3 py-2">
                <img v-if="product.featured_image_url" :src="product.featured_image_url" alt="" class="size-8 rounded object-cover" />
                <span v-else class="size-8 rounded bg-slate-100" />
                <span class="min-w-0 flex-1 truncate text-sm text-slate-800">{{ product.name }}</span>
                <button type="button" class="text-slate-400 hover:text-rose-600" :aria-label="`Remove ${product.name}`" @click="remove(product.id)">
                    <AppIcon name="x" class="size-4" />
                </button>
            </li>
        </ul>
        <p v-if="error" class="form-error">{{ error }}</p>
    </div>
</template>
