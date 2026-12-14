<script setup lang="ts">
import { useId } from 'vue';

withDefaults(
    defineProps<{
        label?: string;
        type?: string;
        error?: string;
        hint?: string;
        placeholder?: string;
        autocomplete?: string;
        required?: boolean;
        disabled?: boolean;
    }>(),
    { type: 'text' },
);

const model = defineModel<string | number | null>();
const id = useId();
</script>

<template>
    <div>
        <label v-if="label" :for="id" class="form-label">
            {{ label }}<span v-if="required" class="text-rose-500"> *</span>
        </label>
        <input
            :id="id"
            v-model="model"
            :type="type"
            :placeholder="placeholder"
            :autocomplete="autocomplete"
            :required="required"
            :disabled="disabled"
            :aria-invalid="!!error"
            :aria-describedby="error ? `${id}-error` : undefined"
            :class="['form-control', { 'form-control-error': error }]"
        />
        <p v-if="error" :id="`${id}-error`" class="form-error">{{ error }}</p>
        <p v-else-if="hint" class="mt-1 text-xs text-slate-500">{{ hint }}</p>
    </div>
</template>
