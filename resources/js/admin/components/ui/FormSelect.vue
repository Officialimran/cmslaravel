<script setup lang="ts" generic="T extends string | number | null">
import { useId } from 'vue';

defineProps<{
    label?: string;
    options: { value: T; label: string }[];
    error?: string;
    placeholder?: string;
    required?: boolean;
    disabled?: boolean;
}>();

const model = defineModel<T>();
const id = useId();
</script>

<template>
    <div>
        <label v-if="label" :for="id" class="form-label">
            {{ label }}<span v-if="required" class="text-rose-500"> *</span>
        </label>
        <select
            :id="id"
            v-model="model"
            :required="required"
            :disabled="disabled"
            :aria-invalid="!!error"
            :class="['form-control', { 'form-control-error': error }]"
        >
            <option v-if="placeholder !== undefined" :value="null">{{ placeholder }}</option>
            <option v-for="option in options" :key="String(option.value)" :value="option.value">
                {{ option.label }}
            </option>
        </select>
        <p v-if="error" class="form-error">{{ error }}</p>
    </div>
</template>
