<script setup lang="ts">
import { ref } from 'vue';
import RichTextEditor from '@admin/components/editor/RichTextEditor.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import WidgetFieldInput from '@admin/components/widgets/WidgetFieldInput.vue';
import WidgetItemsEditor from '@admin/components/widgets/WidgetItemsEditor.vue';
import { useDragReorder } from '@admin/composables/useDragReorder';
import type { WidgetDraft, WidgetField, WidgetTypeDefinition } from '@admin/types';

/**
 * The widgets of a content item (a post), Elementor style: widgets are added from the palette
 * (WidgetPicker); here their common fields (title, subtitle, content, image), custom fields and
 * entries are filled in and they are dragged into order. Widgets of a deactivated type stay editable.
 */
const props = withDefaults(
    defineProps<{
        types: WidgetTypeDefinition[];
        /** Validation errors of the whole form. */
        errors: Record<string, string | undefined>;
        /** Path of the list in the request, to match errors. */
        path?: string;
    }>(),
    { path: 'widgets' },
);

const widgets = defineModel<WidgetDraft[]>({ required: true });

const { handleIndex, dragIndex, move, onDragStart, onDragEnter, onDragEnd } = useDragReorder(widgets);

/** Saved widgets start collapsed, new ones open. */
const collapsed = ref(new Set<string>(widgets.value.map((widget) => widget.uid)));

function typeOf(widget: WidgetDraft): WidgetTypeDefinition | undefined {
    return props.types.find((type) => type.key === widget.type);
}

function commonField(type: WidgetTypeDefinition | undefined, key: string): WidgetField | undefined {
    return type?.common_fields.find((field) => field.key === key);
}

function remove(index: number): void {
    widgets.value = widgets.value.filter((_, position) => position !== index);
}

function toggle(widget: WidgetDraft): void {
    collapsed.value.has(widget.uid) ? collapsed.value.delete(widget.uid) : collapsed.value.add(widget.uid);
}

function error(index: number, key: string): string | undefined {
    return props.errors[`${props.path}.${index}.${key}`];
}

function hasErrors(index: number): boolean {
    return Object.entries(props.errors).some(([key, message]) => message && key.startsWith(`${props.path}.${index}.`));
}

function summary(widget: WidgetDraft): string {
    return widget.title || widget.subtitle || '';
}
</script>

<template>
    <div>
        <p v-if="errors[path]" class="form-error mb-3">{{ errors[path] }}</p>
        <p v-if="widgets.length === 0" class="rounded-lg border-2 border-dashed border-slate-200 px-4 py-6 text-center text-sm text-slate-500">
            No widgets yet. Choose one under “Add widget” to add testimonials, FAQs, galleries and more.
        </p>

        <ol class="space-y-3">
            <li
                v-for="(widget, index) in widgets"
                :key="widget.uid"
                :draggable="handleIndex === index"
                :class="[
                    'rounded-xl border bg-white transition',
                    dragIndex === index ? 'border-indigo-300 bg-indigo-50/60 opacity-70' : hasErrors(index) ? 'border-rose-300' : 'border-slate-200',
                ]"
                @dragstart="onDragStart(index, $event)"
                @dragenter.prevent="onDragEnter(index)"
                @dragover.prevent
                @drop.prevent
                @dragend="onDragEnd"
            >
                <div class="flex items-center gap-2 px-3 py-2.5">
                    <button
                        type="button"
                        class="cursor-grab rounded p-1 text-slate-400 hover:text-slate-600 active:cursor-grabbing"
                        aria-label="Drag to reorder"
                        @mousedown="handleIndex = index"
                        @mouseup="handleIndex = null"
                    >
                        <AppIcon name="grip" />
                    </button>
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                        <AppIcon :name="typeOf(widget)?.icon ?? 'squares'" />
                    </span>
                    <button type="button" class="min-w-0 flex-1 text-left" :aria-expanded="!collapsed.has(widget.uid)" @click="toggle(widget)">
                        <span class="block truncate text-sm font-medium text-slate-900">{{ typeOf(widget)?.label ?? widget.type }}</span>
                        <span class="block truncate text-xs text-slate-500">{{ summary(widget) || (widget.id ? 'No title' : 'New widget') }}</span>
                    </button>
                    <span v-if="hasErrors(index)" class="text-xs font-medium text-rose-600">Needs attention</span>
                    <AppButton variant="ghost" size="sm" icon="arrowUp" :disabled="index === 0" aria-label="Move up" @click="move(index, index - 1)" />
                    <AppButton variant="ghost" size="sm" icon="arrowDown" :disabled="index === widgets.length - 1" aria-label="Move down" @click="move(index, index + 1)" />
                    <AppButton variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" aria-label="Remove widget" @click="remove(index)" />
                </div>

                <div v-show="!collapsed.has(widget.uid) || hasErrors(index)" class="space-y-4 border-t border-slate-100 p-4">
                    <p v-if="!typeOf(widget)" class="rounded-md bg-amber-50 p-3 text-xs text-amber-800">
                        The widget “{{ widget.type }}” no longer exists under Widgets. Only the common fields can be edited.
                    </p>
                    <p v-if="error(index, 'type')" class="form-error">{{ error(index, 'type') }}</p>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormInput v-model="widget.title" label="Title" :required="commonField(typeOf(widget), 'title')?.required" :error="error(index, 'title')" />
                        <FormInput v-model="widget.subtitle" label="Subtitle" :required="commonField(typeOf(widget), 'subtitle')?.required" :error="error(index, 'subtitle')" />
                    </div>
                    <RichTextEditor v-model="widget.content" label="Content" :required="commonField(typeOf(widget), 'content')?.required" :error="error(index, 'content')" />
                    <WidgetFieldInput
                        v-if="commonField(typeOf(widget), 'image')"
                        v-model="widget.image"
                        v-model:preview-url="widget.image_url"
                        :field="commonField(typeOf(widget), 'image')!"
                        :error="error(index, 'image')"
                    />

                    <div v-if="typeOf(widget)?.fields.length" class="grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
                        <div v-for="field in typeOf(widget)!.fields" :key="field.key" :class="{ 'sm:col-span-2': ['richtext', 'textarea', 'image'].includes(field.type) }">
                            <WidgetFieldInput
                                v-model="widget.fields[field.key]"
                                :preview-url="(widget.fields[`${field.key}_url`] as string | null | undefined) ?? null"
                                :field="field"
                                :error="error(index, `fields.${field.key}`)"
                                @update:preview-url="(url) => (widget.fields[`${field.key}_url`] = url)"
                            />
                        </div>
                    </div>

                    <div v-if="typeOf(widget)?.items" class="border-t border-slate-100 pt-4">
                        <WidgetItemsEditor v-model="widget.items" :type="typeOf(widget)!" :errors="errors" :path="`${path}.${index}.items`" />
                    </div>
                </div>
            </li>
        </ol>
    </div>
</template>
