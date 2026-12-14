<script setup lang="ts">
import { computed, ref } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import WidgetFieldInput from '@admin/components/widgets/WidgetFieldInput.vue';
import { useDragReorder } from '@admin/composables/useDragReorder';
import { itemSummary, newItem } from '@admin/lib/widgets';
import type { WidgetTypeDefinition, WidgetValues } from '@admin/types';

/**
 * The repeatable entries of a widget (FAQ questions, gallery images, …): add, remove and reorder
 * them, each with the entry fields its type defines. Entries form an accordion: all start
 * collapsed and opening one closes the others (an entry with errors always shows its fields).
 */
const props = defineProps<{
    type: WidgetTypeDefinition;
    /** Validation errors of the whole form. */
    errors: Record<string, string | undefined>;
    /** Path of the entries in the request ("widgets.0.items"), to match errors. */
    path: string;
}>();

const items = defineModel<WidgetValues[]>({ required: true });

const { handleIndex, dragIndex, move, onDragStart, onDragEnter, onDragEnd } = useDragReorder(items);

const definition = computed(() => props.type.items!);
/** The id of the one open entry, if any. */
const expandedId = ref<string | null>(null);

function isExpanded(item: WidgetValues): boolean {
    return expandedId.value === String(item.id);
}

function toggle(item: WidgetValues): void {
    expandedId.value = isExpanded(item) ? null : String(item.id);
}

function add(): void {
    const item = newItem(props.type);
    items.value = [...items.value, item];
    expandedId.value = String(item.id);
}

function remove(index: number): void {
    items.value = items.value.filter((_, position) => position !== index);
}

function hasErrors(index: number): boolean {
    return Object.entries(props.errors).some(([key, message]) => message && key.startsWith(`${props.path}.${index}.`));
}
</script>

<template>
    <div>
        <div class="mb-3 flex items-center justify-between">
            <p class="text-sm font-medium text-slate-800">
                {{ definition.label }} <span class="font-normal text-slate-500">({{ items.length }})</span>
            </p>
            <p class="text-xs text-slate-500">
                <template v-if="definition.min > 0">At least {{ definition.min }}, </template>at most {{ definition.max }}.
            </p>
        </div>
        <p v-if="errors[path]" class="form-error mb-2">{{ errors[path] }}</p>

        <ol class="space-y-2">
            <li
                v-for="(item, index) in items"
                :key="String(item.id)"
                :draggable="handleIndex === index"
                :class="[
                    'rounded-lg border bg-white transition',
                    dragIndex === index ? 'border-indigo-300 bg-indigo-50/60 opacity-70' : hasErrors(index) ? 'border-rose-300' : 'border-slate-200',
                ]"
                @dragstart="onDragStart(index, $event)"
                @dragenter.prevent="onDragEnter(index)"
                @dragover.prevent
                @drop.prevent
                @dragend="onDragEnd"
            >
                <div class="flex items-center gap-2 px-3 py-2">
                    <button
                        type="button"
                        class="cursor-grab rounded p-1 text-slate-400 hover:text-slate-600 active:cursor-grabbing"
                        aria-label="Drag to reorder"
                        @mousedown="handleIndex = index"
                        @mouseup="handleIndex = null"
                    >
                        <AppIcon name="grip" />
                    </button>
                    <button
                        type="button"
                        class="flex min-w-0 flex-1 items-center gap-2 text-left text-sm text-slate-800"
                        :aria-expanded="isExpanded(item)"
                        @click="toggle(item)"
                    >
                        <svg
                            :class="['size-4 shrink-0 text-slate-400 transition-transform', { 'rotate-90': isExpanded(item) }]"
                            viewBox="0 0 20 20"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.17 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                        </svg>
                        <span class="truncate">
                            <span class="text-slate-400">{{ definition.singular }} {{ index + 1 }}</span>
                            <span v-if="itemSummary(type, item)">: {{ itemSummary(type, item) }}</span>
                        </span>
                    </button>
                    <span v-if="hasErrors(index)" class="text-xs font-medium text-rose-600">Needs attention</span>
                    <AppButton variant="ghost" size="sm" icon="arrowUp" :disabled="index === 0" aria-label="Move up" @click="move(index, index - 1)" />
                    <AppButton variant="ghost" size="sm" icon="arrowDown" :disabled="index === items.length - 1" aria-label="Move down" @click="move(index, index + 1)" />
                    <AppButton variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" :aria-label="`Remove ${definition.singular}`" @click="remove(index)" />
                </div>
                <div v-show="isExpanded(item) || hasErrors(index)" class="grid gap-4 border-t border-slate-100 p-3 sm:grid-cols-2">
                    <div v-for="field in definition.fields" :key="field.key" :class="{ 'sm:col-span-2': ['richtext', 'textarea', 'image'].includes(field.type) }">
                        <WidgetFieldInput
                            v-model="item[field.key]"
                            :preview-url="(item[`${field.key}_url`] as string | null | undefined) ?? null"
                            :field="field"
                            :error="errors[`${path}.${index}.${field.key}`]"
                            @update:preview-url="(url) => (item[`${field.key}_url`] = url)"
                        />
                    </div>
                </div>
            </li>
        </ol>

        <AppButton class="mt-3" variant="secondary" size="sm" icon="plus" :disabled="items.length >= definition.max" @click="add">Add {{ definition.singular.toLowerCase() }}</AppButton>
    </div>
</template>
