<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import StockItemLines from '@admin/components/ecommerce/StockItemLines.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import type { ManualStockMovementType, StockLine, StockReasons, WarehouseOption } from '@admin/types';

const props = defineProps<{ type: ManualStockMovementType; warehouses: WarehouseOption[]; reasons: StockReasons }>();

const types: { value: ManualStockMovementType; label: string; description: string }[] = [
    { value: 'stock_in', label: 'Stock in', description: 'Add received stock, e.g. a supplier delivery.' },
    { value: 'stock_out', label: 'Stock out', description: 'Remove stock that is damaged, lost or used.' },
    { value: 'adjustment', label: 'Stock count', description: 'Enter counted quantities; the difference is recorded.' },
];

const form = useForm({
    type: props.type,
    warehouse_id: (props.warehouses.find((warehouse) => warehouse.is_default)?.id ?? props.warehouses[0]?.id ?? '') as number | string,
    reason: props.reasons[props.type][0] ?? '',
    reference: '',
    note: '',
    lines: [] as StockLine[],
});

const lineMode = computed(() => ({ stock_in: 'in', stock_out: 'out', adjustment: 'count' })[form.type] as 'in' | 'out' | 'count');
const totalUnits = computed(() => form.lines.reduce((sum, line) => sum + (Number(line.quantity) || 0), 0));

function selectType(type: ManualStockMovementType): void {
    form.type = type;
    form.reason = props.reasons[type][0] ?? '';
    form.clearErrors();
}

function submit(): void {
    form.transform(({ lines, ...data }) => ({
        ...data,
        items: lines.map((line) => ({ product_id: line.item.product_id, product_variation_id: line.item.product_variation_id, quantity: line.quantity })),
    })).post('/admin/stock-movements');
}
</script>

<template>
    <Head title="Stock entry" />
    <PageHeader title="Stock entry" description="Record stock received, removed or counted in one warehouse.">
        <template #actions>
            <AppButton variant="secondary" href="/admin/stock-movements">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <div class="grid gap-3 sm:grid-cols-3" role="radiogroup" aria-label="Entry type">
                <button
                    v-for="option in types"
                    :key="option.value"
                    type="button"
                    role="radio"
                    :aria-checked="form.type === option.value"
                    class="card p-4 text-left transition"
                    :class="form.type === option.value ? 'ring-2 ring-indigo-500' : 'hover:ring-2 hover:ring-indigo-200'"
                    @click="selectType(option.value)"
                >
                    <p class="font-medium text-slate-900">{{ option.label }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ option.description }}</p>
                </button>
            </div>
            <p v-if="form.errors.type" class="form-error">{{ form.errors.type }}</p>

            <div class="card p-5">
                <h2 class="mb-3 font-semibold text-slate-900">Items</h2>
                <StockItemLines v-model="form.lines" :warehouse-id="form.warehouse_id" :mode="lineMode" :errors="form.errors" />
            </div>
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <FormSelect
                    v-model="form.warehouse_id"
                    label="Warehouse"
                    :options="warehouses.map((w) => ({ value: w.id, label: w.name }))"
                    :error="form.errors.warehouse_id"
                    required
                />
                <FormSelect v-model="form.reason" label="Reason" :options="reasons[form.type].map((r) => ({ value: r, label: r }))" :error="form.errors.reason" required />
                <FormInput v-model="form.reference" label="Reference" placeholder="PO number, invoice, ticket…" :error="form.errors.reference" />
                <FormTextarea v-model="form.note" label="Note" :rows="3" :error="form.errors.note" />
            </div>
            <div class="card p-5 text-sm text-slate-600">
                <p>
                    {{ form.lines.length }} {{ form.lines.length === 1 ? 'item' : 'items' }}
                    <template v-if="form.type !== 'adjustment'"> · {{ totalUnits }} units</template>
                </p>
                <p class="mt-1 text-xs text-slate-500">All lines are saved together. If any line lacks stock, nothing is saved.</p>
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing" :disabled="form.lines.length === 0">Save entry</AppButton>
        </div>
    </form>
</template>
