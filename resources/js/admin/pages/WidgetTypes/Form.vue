<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { icons, type IconName } from '@admin/components/ui/icons';
import SchemaFieldsEditor from '@admin/components/widgets/SchemaFieldsEditor.vue';
import WidgetFieldInput from '@admin/components/widgets/WidgetFieldInput.vue';
import { makeItemId, valuesFor } from '@admin/lib/widgets';
import type { WidgetCommonField, WidgetField, WidgetFieldDraft, WidgetFieldType, WidgetTypeRecord, WidgetValues } from '@admin/types';

const props = defineProps<{
    type: WidgetTypeRecord | null;
    commonFields: WidgetCommonField[];
    fieldTypes: WidgetFieldType[];
}>();

const isEditing = computed(() => props.type !== null);
const inUse = computed(() => (props.type?.widgets_count ?? 0) > 0);

const commonFieldLabels: Record<WidgetCommonField, { label: string; description: string }> = {
    title: { label: 'Title', description: 'A one-line heading.' },
    subtitle: { label: 'Subtitle', description: 'A one-line subheading.' },
    content: { label: 'Content', description: 'Rich text.' },
    image: { label: 'Image', description: 'One image from the Media Library.' },
};

function drafts(fields: WidgetField[] | undefined): WidgetFieldDraft[] {
    return (fields ?? []).map((field) => ({ ...field, uid: makeItemId(), default: field.default as WidgetFieldDraft['default'], options: field.options.map((option) => ({ ...option })) }));
}

const form = useForm({
    key: props.type?.key ?? '',
    label: props.type?.label ?? '',
    description: props.type?.description ?? '',
    icon: (props.type?.icon ?? 'squares') as string,
    is_active: props.type?.is_active ?? true,
    position: props.type?.position ?? null,
    required: [...(props.type?.required ?? [])] as WidgetCommonField[],
    fields: drafts(props.type?.fields),
    has_items: props.type?.items != null,
    items: {
        label: props.type?.items?.label ?? 'Items',
        singular: props.type?.items?.singular ?? 'Item',
        min: props.type?.items?.min ?? 1,
        max: props.type?.items?.max ?? 50,
        fields: drafts(props.type?.items?.fields),
    },
});

const errors = computed(() => form.errors as Record<string, string | undefined>);

/* The key follows the label until it is edited by hand (new types only). */
const keyTouched = ref(isEditing.value);

function setLabel(label: string | number | null | undefined): void {
    form.label = String(label ?? '');

    if (!keyTouched.value) {
        form.key = form.label.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^[^a-z]+|_+$/g, '').slice(0, 50);
    }
}

function setKey(key: string | number | null | undefined): void {
    form.key = String(key ?? '');
    keyTouched.value = true;
}

function toggleRequired(field: WidgetCommonField, required: boolean): void {
    form.required = required ? [...form.required, field] : form.required.filter((candidate) => candidate !== field);
}

/* Icons */
const iconNames = Object.keys(icons) as IconName[];
const iconSearch = ref('');
const visibleIcons = computed(() => iconNames.filter((name) => name.toLowerCase().includes(iconSearch.value.trim().toLowerCase())));

/* Live preview: the widget form fields as admins will see them, with throwaway values. */
function stripDraft(field: WidgetFieldDraft): WidgetField {
    const { uid: _uid, ...definition } = field;

    return { ...definition, key: definition.key || _uid, label: definition.label || 'Untitled field', hint: definition.hint || null };
}

const previewFields = computed(() => form.fields.map(stripDraft));
const previewItemFields = computed(() => form.items.fields.map(stripDraft));
const previewValues = reactive<{ fields: WidgetValues; item: WidgetValues }>({ fields: {}, item: {} });

function resetPreview(): void {
    previewValues.fields = valuesFor(previewFields.value);
    previewValues.item = valuesFor(previewItemFields.value);
}

resetPreview();

function submit(): void {
    form.transform((data) => {
        const clean = (fields: WidgetFieldDraft[]) => fields.map(({ uid: _uid, ...field }) => field);
        const { has_items: hasItems, ...rest } = data;

        return {
            ...rest,
            fields: clean(data.fields),
            items: hasItems ? { ...data.items, fields: clean(data.items.fields) } : null,
        };
    });

    if (props.type) {
        form.put(`/admin/widget-types/${props.type.id}`, { preserveScroll: true });
    } else {
        form.post('/admin/widget-types', { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="isEditing ? `Edit widget: ${type!.label}` : 'New widget'" />
    <PageHeader
        :title="isEditing ? `Edit widget: ${type!.label}` : 'New widget'"
        description="Every widget has a title, subtitle, content and image. Add its own custom fields, and optionally repeatable entries."
    >
        <template #actions>
            <AppButton variant="secondary" href="/admin/widget-types">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 xl:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6 xl:col-span-2">
            <div class="card space-y-4 p-5">
                <h2 class="text-sm font-semibold text-slate-900">Type</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormInput :model-value="form.label" label="Name" required :error="form.errors.label" @update:model-value="setLabel" />
                    <FormInput
                        :model-value="form.key"
                        label="Key"
                        :hint="isEditing ? 'Fixed: widgets and API consumers refer to the type by its key.' : 'Identifies the type in the API. Cannot be changed later.'"
                        :disabled="isEditing"
                        required
                        :error="form.errors.key"
                        @update:model-value="setKey"
                    />
                </div>
                <FormTextarea v-model="form.description" label="Description" :rows="2" :error="form.errors.description" />

                <div>
                    <p class="form-label">Icon</p>
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white"><AppIcon :name="form.icon as IconName" /></span>
                        <input v-model="iconSearch" type="search" class="form-control" placeholder="Search icons…" aria-label="Search icons" />
                    </div>
                    <div class="mt-2 grid max-h-40 grid-cols-8 gap-1 overflow-y-auto rounded-lg border border-slate-200 p-2 sm:grid-cols-12">
                        <button
                            v-for="name in visibleIcons"
                            :key="name"
                            type="button"
                            :title="name"
                            :aria-label="name"
                            :aria-pressed="form.icon === name"
                            :class="['flex aspect-square items-center justify-center rounded-md transition', form.icon === name ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100']"
                            @click="form.icon = name"
                        >
                            <AppIcon :name="name" />
                        </button>
                    </div>
                    <p v-if="form.errors.icon" class="form-error">{{ form.errors.icon }}</p>
                </div>
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-semibold text-slate-900">Common fields</h2>
                <p class="mt-1 text-xs text-slate-500">Every widget has these four fields. Choose which must be filled.</p>
                <ul class="mt-4 divide-y divide-slate-100">
                    <li v-for="field in commonFields" :key="field" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="text-sm font-medium text-slate-800">{{ commonFieldLabels[field]?.label ?? field }}</p>
                            <p class="text-xs text-slate-500">{{ commonFieldLabels[field]?.description }}</p>
                        </div>
                        <FormCheckbox :model-value="form.required.includes(field)" label="Required" @update:model-value="toggleRequired(field, Boolean($event))" />
                    </li>
                </ul>
                <p v-if="form.errors.required" class="form-error">{{ form.errors.required }}</p>
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-semibold text-slate-900">Custom fields</h2>
                <p class="mb-4 mt-1 text-xs text-slate-500">Fields of this type only. For example, a testimonial could have Name, Designation, Rating and Client image.</p>
                <SchemaFieldsEditor v-model="form.fields" :field-types="fieldTypes" :errors="errors" path="fields" noun="field" />
            </div>

            <div class="card p-5">
                <FormCheckbox
                    v-model="form.has_items"
                    label="Repeatable entries"
                    description="Optional. A list of entries with their own fields, such as FAQ questions, gallery images or slides."
                />
                <div v-if="form.has_items" class="mt-5 space-y-4">
                    <div class="grid gap-4 sm:grid-cols-4">
                        <FormInput v-model="form.items.label" label="List name" placeholder="Slides" required :error="errors['items.label']" />
                        <FormInput v-model="form.items.singular" label="One entry" placeholder="Slide" required :error="errors['items.singular']" />
                        <FormInput v-model.number="form.items.min" type="number" label="Minimum" :error="errors['items.min']" />
                        <FormInput v-model.number="form.items.max" type="number" label="Maximum" :error="errors['items.max']" />
                    </div>
                    <p v-if="errors['items.fields']" class="form-error">{{ errors['items.fields'] }}</p>
                    <SchemaFieldsEditor v-model="form.items.fields" :field-types="fieldTypes" :errors="errors" path="items.fields" noun="field" />
                </div>
            </div>
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <FormCheckbox v-model="form.is_active" label="Active" description="Inactive types cannot be added to posts or blogs and are left out of the public API; existing widgets keep working." />
                <FormInput
                    :model-value="form.position ?? ''"
                    type="number"
                    label="Order"
                    hint="Position in the type lists (lowest first)."
                    :error="form.errors.position"
                    @update:model-value="form.position = $event === '' || $event === null ? null : Number($event)"
                />
                <p v-if="inUse" class="rounded-md bg-amber-50 p-3 text-xs text-amber-800">
                    Used by {{ type!.widgets_count }} widget(s) on posts and blogs. Fields you add appear in them with their default; fields you remove are no longer shown or returned by the API.
                </p>
                <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save widget' : 'Create widget' }}</AppButton>
            </div>

            <div class="card p-5">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">Preview</h2>
                    <AppButton variant="ghost" size="sm" @click="resetPreview">Reset</AppButton>
                </div>
                <p class="mt-1 text-xs text-slate-500">The fields of this type, as a form. Values here are not saved.</p>
                <div class="mt-4 space-y-4">
                    <div class="flex flex-wrap gap-1">
                        <AppBadge v-for="field in commonFields" :key="field" color="indigo">{{ commonFieldLabels[field]?.label ?? field }}{{ form.required.includes(field) ? ' *' : '' }}</AppBadge>
                    </div>
                    <WidgetFieldInput v-for="field in previewFields" :key="`f-${field.key}`" v-model="previewValues.fields[field.key]" :field="field" />
                    <div v-if="form.has_items && previewItemFields.length" class="space-y-4 rounded-lg border border-dashed border-slate-300 p-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ form.items.singular || 'Entry' }} #1</p>
                        <WidgetFieldInput v-for="field in previewItemFields" :key="`i-${field.key}`" v-model="previewValues.item[field.key]" :field="field" />
                    </div>
                </div>
            </div>
        </div>
    </form>
</template>
