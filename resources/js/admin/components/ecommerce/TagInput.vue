<script setup lang="ts">
import { ref, useId } from 'vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';

/** Free-text tags: type and press Enter or comma to add; tags are created on save. */
const props = withDefaults(defineProps<{ label?: string; error?: string; max?: number }>(), { max: 30 });

const tags = defineModel<string[]>({ default: () => [] });
const draft = ref('');
const id = useId();

function add(): void {
    const values = draft.value
        .split(',')
        .map((value) => value.trim())
        .filter((value) => value !== '' && value.length <= 50);

    for (const value of values) {
        if (tags.value.length < props.max && !tags.value.some((tag) => tag.toLowerCase() === value.toLowerCase())) {
            tags.value = [...tags.value, value];
        }
    }

    draft.value = '';
}

function remove(index: number): void {
    tags.value = tags.value.filter((_, position) => position !== index);
}

function onBackspace(): void {
    if (draft.value === '' && tags.value.length > 0) {
        remove(tags.value.length - 1);
    }
}
</script>

<template>
    <div>
        <label v-if="label" :for="id" class="form-label">{{ label }}</label>
        <div class="form-control flex flex-wrap items-center gap-1.5" :class="{ 'form-control-error': error }">
            <span v-for="(tag, index) in tags" :key="tag" class="inline-flex items-center gap-1 rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">
                {{ tag }}
                <button type="button" class="text-indigo-400 hover:text-indigo-700" :aria-label="`Remove ${tag}`" @click="remove(index)">
                    <AppIcon name="x" class="size-3" />
                </button>
            </span>
            <input
                :id="id"
                v-model="draft"
                type="text"
                class="min-w-24 flex-1 border-0 bg-transparent p-0 text-sm focus:ring-0 focus:outline-none"
                placeholder="Add a tag…"
                @keydown.enter.prevent="add"
                @keydown.,.prevent="add"
                @keydown.backspace="onBackspace"
                @blur="add"
            />
        </div>
        <p v-if="error" class="form-error">{{ error }}</p>
        <p v-else class="mt-1 text-xs text-slate-500">Press Enter or comma to add.</p>
    </div>
</template>
