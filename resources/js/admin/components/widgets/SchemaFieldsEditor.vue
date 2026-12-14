<script setup lang="ts">
import { computed, ref } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import { useDragReorder } from '@admin/composables/useDragReorder';
import { makeItemId } from '@admin/lib/widgets';
import type { WidgetFieldDraft, WidgetFieldType } from '@admin/types';

/**
 * Builds a list of field definitions (a widget type's custom fields, or the fields of its entries):
 * key, label, kind, required, default, hint, choices (select) and limits (number).
 */
const props = withDefaults(
    defineProps<{
        fieldTypes: WidgetFieldType[];
        /** Validation errors of the whole form. */
        errors: Record<string, string | undefined>;
        /** Path of this list in the request ("fields", "items.fields"), to match errors. */
        path: string;
        /** Singular noun for the buttons ("field"). */
        noun?: string;
        max?: number;
    }>(),
    { noun: 'field', max: 30 },
);

const fields = defineModel<WidgetFieldDraft[]>({ required: true });

const { handleIndex, dragIndex, move, onDragStart, onDragEnter, onDragEnd } = useDragReorder(fields);

const kindLabels: Record<WidgetFieldType, string> = {
    text: 'Text (one line)',
    textarea: 'Text (several lines)',
    richtext: 'Rich text',
    image: 'Image (Media Library)',
    url: 'Link',
    number: 'Number',
    boolean: 'Yes / no',
    select: 'Choice list',
};

const kindOptions = computed(() => props.fieldTypes.map((type) => ({ value: type, label: kindLabels[type] ?? type })));

/** Keys typed by hand are kept; otherwise the key follows the label. */
const keyTouched = ref(new Set<string>(fields.value.filter((field) => field.key !== '').map((field) => field.uid)));

function toKey(label: string): string {
    return label
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^[^a-z]+|_+$/g, '')
        .slice(0, 50);
}

function setLabel(field: WidgetFieldDraft, label: string | number | null | undefined): void {
    field.label = String(label ?? '');

    if (!keyTouched.value.has(field.uid)) {
        field.key = toKey(field.label);
    }
}

function setKey(field: WidgetFieldDraft, key: string | number | null | undefined): void {
    field.key = String(key ?? '');
    keyTouched.value.add(field.uid);
}

/** Switching kinds resets what only made sense for the previous kind. */
function setKind(field: WidgetFieldDraft, kind: WidgetFieldType): void {
    field.type = kind;
    field.default = kind === 'boolean' ? false : null;

    if (kind === 'boolean') {
        field.required = false;
    }

    if (kind === 'select' && field.options.length === 0) {
        field.options = [{ value: '', label: '' }];
    }
}

function add(): void {
    fields.value = [
        ...fields.value,
        { uid: makeItemId(), key: '', label: '', type: 'text', required: false, default: null, hint: null, options: [], min: null, max: null },
    ];
}

function remove(index: number): void {
    fields.value = fields.value.filter((_, position) => position !== index);
}

function addOption(field: WidgetFieldDraft): void {
    field.options = [...field.options, { value: '', label: '' }];
}

function removeOption(field: WidgetFieldDraft, index: number): void {
    field.options = field.options.filter((_, position) => position !== index);

    if (!field.options.some((option) => option.value === field.default)) {
        field.default = null;
    }
}

function error(index: number, attribute: string): string | undefined {
    return props.errors[`${props.path}.${index}.${attribute}`];
}

function optionError(index: number): string | undefined {
    const prefix = `${props.path}.${index}.options`;

    return Object.entries(props.errors).find(([key, message]) => message && (key === prefix || key.startsWith(`${prefix}.`)))?.[1];
}

function hasErrors(index: number): boolean {
    return Object.entries(props.errors).some(([key, message]) => message && key.startsWith(`${props.path}.${index}.`));
}

/** The default as a select value / text, for the "Default" input. */
function defaultText(field: WidgetFieldDraft): string {
    return field.default === null || field.default === undefined ? '' : String(field.default);
}
</script>

<template>
    <div>
        <p v-if="fields.length === 0" class="rounded-lg border-2 border-dashed border-slate-200 px-4 py-6 text-center text-sm text-slate-500">
            No {{ noun }}s yet.
        </p>

        <ol class="space-y-3">
            <li
                v-for="(field, index) in fields"
                :key="field.uid"
                :draggable="handleIndex === index"
                :class="[
                    'rounded-lg border bg-white p-4 transition',
                    dragIndex === index ? 'border-indigo-300 bg-indigo-50/60 opacity-70' : hasErrors(index) ? 'border-rose-300' : 'border-slate-200',
                ]"
                @dragstart="onDragStart(index, $event)"
                @dragenter.prevent="onDragEnter(index)"
                @dragover.prevent
                @drop.prevent
                @dragend="onDragEnd"
            >
                <div class="mb-3 flex items-center gap-2">
                    <button
                        type="button"
                        class="cursor-grab rounded p-1 text-slate-400 hover:text-slate-600 active:cursor-grabbing"
                        aria-label="Drag to reorder"
                        @mousedown="handleIndex = index"
                        @mouseup="handleIndex = null"
                    >
                        <AppIcon name="grip" />
                    </button>
                    <span class="text-xs font-medium text-slate-400">#{{ index + 1 }}</span>
                    <span class="truncate text-sm font-medium text-slate-800">{{ field.label || `New ${noun}` }}</span>
                    <div class="ml-auto flex shrink-0 items-center">
                        <AppButton variant="ghost" size="sm" icon="arrowUp" :disabled="index === 0" aria-label="Move up" @click="move(index, index - 1)" />
                        <AppButton variant="ghost" size="sm" icon="arrowDown" :disabled="index === fields.length - 1" aria-label="Move down" @click="move(index, index + 1)" />
                        <AppButton variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" :aria-label="`Remove ${noun}`" @click="remove(index)" />
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <FormInput :model-value="field.label" label="Label" required :error="error(index, 'label')" @update:model-value="setLabel(field, $event)" />
                    <FormInput
                        :model-value="field.key"
                        label="Key"
                        hint="Used in the API and templates."
                        required
                        :error="error(index, 'key')"
                        @update:model-value="setKey(field, $event)"
                    />
                    <FormSelect
                        :model-value="field.type"
                        label="Kind"
                        :options="kindOptions"
                        :error="error(index, 'type')"
                        @update:model-value="setKind(field, $event as WidgetFieldType)"
                    />

                    <div class="sm:col-span-2">
                        <FormInput v-model="field.hint" label="Help text" placeholder="Optional" :error="error(index, 'hint')" />
                    </div>

                    <!-- Default value, entered like the field itself. -->
                    <div class="flex items-end">
                        <FormCheckbox v-if="field.type === 'boolean'" :model-value="Boolean(field.default)" label="On by default" @update:model-value="field.default = $event" />
                        <FormSelect
                            v-else-if="field.type === 'select'"
                            :model-value="defaultText(field)"
                            label="Default"
                            class="w-full"
                            :options="[{ value: '', label: 'None' }, ...field.options.filter((option) => option.value !== '').map((option) => ({ value: option.value, label: option.label || option.value }))]"
                            @update:model-value="field.default = $event || null"
                        />
                        <FormInput
                            v-else-if="field.type === 'number'"
                            :model-value="defaultText(field)"
                            type="number"
                            label="Default"
                            class="w-full"
                            :error="error(index, 'default')"
                            @update:model-value="field.default = $event === '' || $event === null ? null : Number($event)"
                        />
                        <FormInput
                            v-else-if="['text', 'textarea', 'url'].includes(field.type)"
                            :model-value="defaultText(field)"
                            label="Default"
                            class="w-full"
                            placeholder="Optional"
                            :error="error(index, 'default')"
                            @update:model-value="field.default = $event === '' ? null : String($event)"
                        />
                    </div>

                    <template v-if="field.type === 'number'">
                        <FormInput
                            :model-value="field.min ?? ''"
                            type="number"
                            label="Minimum"
                            :error="error(index, 'min')"
                            @update:model-value="field.min = $event === '' || $event === null ? null : Number($event)"
                        />
                        <FormInput
                            :model-value="field.max ?? ''"
                            type="number"
                            label="Maximum"
                            :error="error(index, 'max')"
                            @update:model-value="field.max = $event === '' || $event === null ? null : Number($event)"
                        />
                    </template>

                    <div v-if="field.type !== 'boolean'" class="flex items-end sm:col-span-3">
                        <FormCheckbox v-model="field.required" label="Required" description="The widget cannot be saved without it." />
                    </div>

                    <div v-if="field.type === 'select'" class="sm:col-span-3">
                        <p class="form-label">Choices<span class="text-rose-500"> *</span></p>
                        <ul class="space-y-2">
                            <li v-for="(option, optionIndex) in field.options" :key="optionIndex" class="flex items-center gap-2">
                                <input v-model="option.label" type="text" class="form-control" placeholder="Label (shown)" :aria-label="`Choice ${optionIndex + 1} label`" />
                                <input v-model="option.value" type="text" class="form-control" placeholder="Value (stored)" :aria-label="`Choice ${optionIndex + 1} value`" />
                                <AppButton variant="ghost" size="sm" icon="x" aria-label="Remove choice" @click="removeOption(field, optionIndex)" />
                            </li>
                        </ul>
                        <p v-if="optionError(index)" class="form-error">{{ optionError(index) }}</p>
                        <AppButton class="mt-2" variant="secondary" size="sm" icon="plus" @click="addOption(field)">Add choice</AppButton>
                    </div>
                </div>
            </li>
        </ol>

        <AppButton class="mt-3" variant="secondary" size="sm" icon="plus" :disabled="fields.length >= max" @click="add">Add {{ noun }}</AppButton>
    </div>
</template>
