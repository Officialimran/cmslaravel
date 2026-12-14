<script setup lang="ts">
import { useId } from 'vue';

defineProps<{ label: string; description?: string; disabled?: boolean }>();

const model = defineModel<boolean>();
const id = useId();
</script>

<template>
    <div class="flex items-start gap-3">
        <input
            :id="id"
            v-model="model"
            type="checkbox"
            :disabled="disabled"
            class="mt-0.5 size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-50"
        />
        <label :for="id" class="text-sm">
            <span class="font-medium text-slate-700">{{ label }}</span>
            <span v-if="description" class="block text-slate-500">{{ description }}</span>
        </label>
    </div>
</template>
