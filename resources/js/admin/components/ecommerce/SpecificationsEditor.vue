<script setup lang="ts">
import AppButton from '@admin/components/ui/AppButton.vue';

/** Descriptive product attributes ("Material: Cotton") shown on the product page. */
const props = defineProps<{ errors: Record<string, string | undefined> }>();

const rows = defineModel<{ uid: string; name: string; value: string }[]>({ default: () => [] });

function add(): void {
    rows.value = [...rows.value, { uid: crypto.randomUUID(), name: '', value: '' }];
}

function remove(uid: string): void {
    rows.value = rows.value.filter((row) => row.uid !== uid);
}

const error = (index: number, field: 'name' | 'value'): string | undefined => props.errors[`specifications.${index}.${field}`];
</script>

<template>
    <div class="space-y-2">
        <p v-if="rows.length === 0" class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500">
            No attributes yet. Add details such as material, fit or warranty.
        </p>
        <div v-for="(row, index) in rows" :key="row.uid" class="grid grid-cols-[1fr_2fr_auto] items-start gap-2">
            <div>
                <input v-model="row.name" type="text" class="form-control" :class="{ 'form-control-error': error(index, 'name') }" placeholder="Name (e.g. Material)" aria-label="Attribute name" />
                <p v-if="error(index, 'name')" class="form-error">{{ error(index, 'name') }}</p>
            </div>
            <div>
                <input v-model="row.value" type="text" class="form-control" :class="{ 'form-control-error': error(index, 'value') }" placeholder="Value (e.g. 100% Cotton)" aria-label="Attribute value" />
                <p v-if="error(index, 'value')" class="form-error">{{ error(index, 'value') }}</p>
            </div>
            <AppButton variant="ghost" size="sm" icon="trash" class="mt-1 text-rose-600" :aria-label="`Remove attribute ${index + 1}`" @click="remove(row.uid)" />
        </div>
        <AppButton variant="secondary" size="sm" icon="plus" @click="add">Add attribute</AppButton>
    </div>
</template>
