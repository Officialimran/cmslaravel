<script setup lang="ts" generic="T extends string | number">
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';

const props = defineProps<{
    label?: string;
    options: { value: T; label: string }[];
    error?: string;
    placeholder?: string;
    disabled?: boolean;
}>();

const model = defineModel<T[]>({ default: () => [] });
const id = useId();
const root = ref<HTMLElement | null>(null);
const open = ref(false);

const selectedOptions = computed(() => props.options.filter((option) => model.value.includes(option.value)));

function toggle(value: T): void {
    model.value = model.value.includes(value) ? model.value.filter((selected) => selected !== value) : [...model.value, value];
}

function closeOnOutsideClick(event: MouseEvent): void {
    if (root.value && !root.value.contains(event.target as Node)) {
        open.value = false;
    }
}

onMounted(() => document.addEventListener('click', closeOnOutsideClick));
onBeforeUnmount(() => document.removeEventListener('click', closeOnOutsideClick));
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="open = false">
        <label v-if="label" :id="`${id}-label`" :for="id" class="form-label">{{ label }}</label>
        <button
            :id="id"
            type="button"
            :disabled="disabled"
            aria-haspopup="listbox"
            :aria-expanded="open"
            :aria-invalid="!!error"
            :class="['form-control flex items-center justify-between gap-2 text-left', { 'form-control-error': error }]"
            @click="open = !open"
        >
            <span v-if="selectedOptions.length === 0" class="text-slate-400">{{ placeholder ?? 'Select…' }}</span>
            <span v-else class="flex min-w-0 flex-wrap gap-1">
                <span v-for="option in selectedOptions" :key="String(option.value)" class="rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">
                    {{ option.label }}
                </span>
            </span>
            <AppIcon name="chevronDown" class="text-slate-400" />
        </button>

        <ul
            v-if="open"
            role="listbox"
            aria-multiselectable="true"
            :aria-labelledby="label ? `${id}-label` : undefined"
            class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg"
        >
            <li v-if="options.length === 0" class="px-3 py-2 text-sm text-slate-500">No options available.</li>
            <li v-for="option in options" :key="String(option.value)" role="option" :aria-selected="model.includes(option.value)">
                <label class="flex cursor-pointer items-start gap-2 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                    <input
                        type="checkbox"
                        :checked="model.includes(option.value)"
                        class="mt-0.5 size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        @change="toggle(option.value)"
                    />
                    <span class="min-w-0 break-words">{{ option.label }}</span>
                </label>
            </li>
        </ul>
        <p v-if="error" class="form-error">{{ error }}</p>
    </div>
</template>
