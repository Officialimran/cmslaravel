<script setup lang="ts">
import { useId } from 'vue';

withDefaults(
    defineProps<{
        label?: string;
        error?: string;
        rows?: number;
        placeholder?: string;
        required?: boolean;
    }>(),
    { rows: 4 },
);

const model = defineModel<string | null>();
const id = useId();
</script>

<template>
    <div>
        <label v-if="label" :for="id" class="form-label">
            {{ label }}<span v-if="required" class="text-rose-500"> *</span>
        </label>
        <textarea
            :id="id"
            v-model="model"
            :rows="rows"
            :placeholder="placeholder"
            :required="required"
            :aria-invalid="!!error"
            :class="['form-control', { 'form-control-error': error }]"
        />
        <p v-if="error" class="form-error">{{ error }}</p>
    </div>
</template>
