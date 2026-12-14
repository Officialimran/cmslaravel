<script setup lang="ts">
import { computed, ref } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import type { WidgetTypeDefinition } from '@admin/types';

/**
 * The "Add widget" button: it opens the list of active widget types; choosing one emits `pick`
 * (the content form adds a widget of that type to its list) and closes the list again.
 */
const props = withDefaults(defineProps<{ types: WidgetTypeDefinition[]; disabled?: boolean }>(), { disabled: false });

const emit = defineEmits<{ pick: [type: WidgetTypeDefinition] }>();

const open = ref(false);
const activeTypes = computed(() => props.types.filter((type) => type.is_active));

function pick(type: WidgetTypeDefinition): void {
    emit('pick', type);
    open.value = false;
}
</script>

<template>
    <div>
        <AppButton
            variant="secondary"
            class="w-full"
            :icon="open ? 'x' : 'plus'"
            :disabled="disabled && !open"
            :aria-expanded="open"
            aria-controls="widget-picker-list"
            @click="open = !open"
        >
            {{ open ? 'Close' : 'Add widget' }}
        </AppButton>
        <p v-if="disabled" class="mt-2 text-xs text-slate-500">This item has the maximum number of widgets.</p>

        <div v-if="open" id="widget-picker-list" class="mt-3">
            <p class="mb-2 text-xs text-slate-500">Choose a widget to add it.</p>
            <p v-if="activeTypes.length === 0" class="text-sm text-amber-700">No active widgets. Create one under Widgets first.</p>
            <div class="grid grid-cols-2 gap-2">
                <button
                    v-for="type in activeTypes"
                    :key="type.key"
                    type="button"
                    :title="type.description || type.label"
                    :disabled="disabled"
                    class="group flex flex-col items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2 py-3 text-center transition hover:border-indigo-300 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="pick(type)"
                >
                    <span class="flex size-9 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 group-hover:bg-indigo-600 group-hover:text-white">
                        <AppIcon :name="type.icon" />
                    </span>
                    <span class="line-clamp-2 text-xs font-medium text-slate-800">{{ type.label }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
