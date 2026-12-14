<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import StockItemLines from '@admin/components/ecommerce/StockItemLines.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import type { StockLine, WarehouseOption } from '@admin/types';

const props = defineProps<{ warehouses: WarehouseOption[] }>();

const source = props.warehouses.find((warehouse) => warehouse.is_default) ?? props.warehouses[0];

const form = useForm({
    from_warehouse_id: (source?.id ?? '') as number | string,
    to_warehouse_id: (props.warehouses.find((warehouse) => warehouse.id !== source?.id)?.id ?? '') as number | string,
    reference: '',
    note: '',
    lines: [] as StockLine[],
});

const options = computed(() => props.warehouses.map((warehouse) => ({ value: warehouse.id, label: warehouse.name })));
const totalUnits = computed(() => form.lines.reduce((sum, line) => sum + (Number(line.quantity) || 0), 0));
const sameWarehouse = computed(() => form.from_warehouse_id !== '' && form.from_warehouse_id === form.to_warehouse_id);

function swap(): void {
    [form.from_warehouse_id, form.to_warehouse_id] = [form.to_warehouse_id, form.from_warehouse_id];
}

function submit(): void {
    form.transform(({ lines, ...data }) => ({
        ...data,
        items: lines.map((line) => ({ product_id: line.item.product_id, product_variation_id: line.item.product_variation_id, quantity: line.quantity })),
    })).post('/admin/stock-transfers');
}
</script>

<template>
    <Head title="New stock transfer" />
    <PageHeader title="New stock transfer" description="Move stock from one warehouse to another.">
        <template #actions>
            <AppButton variant="secondary" href="/admin/stock-transfers">Back</AppButton>
        </template>
    </PageHeader>

    <div v-if="warehouses.length < 2" class="card p-6 text-sm text-slate-600">
        Transfers need at least two active warehouses.
        <AppButton class="ml-2" size="sm" href="/admin/warehouses/create">Add a warehouse</AppButton>
    </div>

    <form v-else class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <div class="card grid items-end gap-4 p-5 sm:grid-cols-[1fr_auto_1fr]">
                <FormSelect v-model="form.from_warehouse_id" label="From" :options="options" :error="form.errors.from_warehouse_id" required />
                <AppButton variant="ghost" icon="truck" aria-label="Swap warehouses" @click="swap">Swap</AppButton>
                <FormSelect
                    v-model="form.to_warehouse_id"
                    label="To"
                    :options="options"
                    :error="form.errors.to_warehouse_id ?? (sameWarehouse ? 'Choose a different destination warehouse.' : undefined)"
                    required
                />
            </div>

            <div class="card p-5">
                <h2 class="mb-3 font-semibold text-slate-900">Items</h2>
                <StockItemLines v-model="form.lines" :warehouse-id="form.from_warehouse_id" mode="transfer" :errors="form.errors" />
            </div>
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <FormInput v-model="form.reference" label="Reference" placeholder="Delivery note, ticket…" :error="form.errors.reference" />
                <FormTextarea v-model="form.note" label="Note" :rows="3" :error="form.errors.note" />
            </div>
            <div class="card p-5 text-sm text-slate-600">
                <p>{{ form.lines.length }} {{ form.lines.length === 1 ? 'item' : 'items' }} · {{ totalUnits }} units</p>
                <p class="mt-1 text-xs text-slate-500">The transfer completes immediately. If any line lacks stock, nothing moves.</p>
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing" :disabled="form.lines.length === 0 || sameWarehouse">Transfer stock</AppButton>
        </div>
    </form>
</template>
