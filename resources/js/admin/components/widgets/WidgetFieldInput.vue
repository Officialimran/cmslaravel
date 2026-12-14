<script setup lang="ts">
import { computed, ref } from 'vue';
import RichTextEditor from '@admin/components/editor/RichTextEditor.vue';
import MediaPickerModal from '@admin/components/media/MediaPickerModal.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import type { MediaFile, WidgetField, WidgetValue } from '@admin/types';

/**
 * One field of a widget type's schema (managed under Widget Types), rendered by its kind. Images are
 * picked from the Media Library: the value is the file's path, `previewUrl` its public URL.
 */
const props = defineProps<{ field: WidgetField; error?: string }>();

const model = defineModel<WidgetValue>();
const previewUrl = defineModel<string | null>('previewUrl', { default: null });

const { can } = usePermissions();
const pickerOpen = ref(false);

const text = computed<string>({
    get: () => (typeof model.value === 'string' || typeof model.value === 'number' ? String(model.value) : ''),
    set: (value) => (model.value = value === '' ? null : value),
});

const number = computed<string | number | null>({
    get: () => (typeof model.value === 'number' ? model.value : ''),
    set: (value) => (model.value = value === '' || value === null ? null : Number(value)),
});

const checked = computed<boolean>({
    get: () => Boolean(model.value),
    set: (value) => (model.value = value),
});


const numberHint = computed(() => {
    const { min, max } = props.field;

    if (min !== null && max !== null) {
        return `Between ${min} and ${max}.`;
    }

    return min !== null ? `At least ${min}.` : max !== null ? `At most ${max}.` : undefined;
});

function selectImage(file: MediaFile): void {
    model.value = file.path;
    previewUrl.value = file.url;
}

function clearImage(): void {
    model.value = null;
    previewUrl.value = null;
}
</script>

<template>
    <FormCheckbox v-if="field.type === 'boolean'" v-model="checked" :label="field.label" :description="field.hint ?? undefined" />

    <FormSelect
        v-else-if="field.type === 'select'"
        v-model="text"
        :label="field.label"
        :options="field.options"
        :required="field.required"
        :error="error"
    />

    <FormInput
        v-else-if="field.type === 'number'"
        v-model="number"
        type="number"
        :label="field.label"
        :hint="field.hint ?? numberHint"
        :required="field.required"
        :error="error"
    />

    <FormTextarea v-else-if="field.type === 'textarea'" v-model="text" :label="field.label" :rows="3" :required="field.required" :error="error" />

    <div v-else-if="field.type === 'richtext'">
        <RichTextEditor v-model="text" :label="field.label" :required="field.required" :error="error" />
        <p v-if="field.hint" class="mt-1 text-xs text-slate-500">{{ field.hint }}</p>
    </div>

    <div v-else-if="field.type === 'image'">
        <p class="form-label">{{ field.label }}<span v-if="field.required" class="text-rose-500"> *</span></p>
        <div :class="['flex items-center gap-3 rounded-lg border p-2', error ? 'border-rose-300' : 'border-slate-200']">
            <img v-if="previewUrl" :src="previewUrl" alt="" class="size-16 shrink-0 rounded-md object-cover" />
            <div v-else class="flex size-16 shrink-0 items-center justify-center rounded-md bg-slate-100 text-xs text-slate-400">No image</div>
            <div class="flex flex-wrap gap-2">
                <AppButton variant="secondary" size="sm" icon="photo" :disabled="!can('media.view')" @click="pickerOpen = true">
                    {{ model ? 'Replace' : 'Choose image' }}
                </AppButton>
                <AppButton v-if="model" variant="ghost" size="sm" icon="x" @click="clearImage">Remove</AppButton>
            </div>
        </div>
        <p v-if="error" class="form-error">{{ error }}</p>
        <p v-else-if="!can('media.view')" class="mt-1 text-xs text-amber-700">You need access to the Media Library to choose images.</p>
        <p v-else-if="field.hint" class="mt-1 text-xs text-slate-500">{{ field.hint }}</p>
        <MediaPickerModal v-model:open="pickerOpen" type="image" @select="selectImage" />
    </div>

    <FormInput
        v-else
        v-model="text"
        :type="field.type === 'url' ? 'url' : 'text'"
        :label="field.label"
        :hint="field.hint ?? (field.type === 'url' ? 'https://…, a site path such as /contact, or #anchor.' : undefined)"
        :placeholder="field.type === 'url' ? 'https://' : undefined"
        :required="field.required"
        :error="error"
    />
</template>
