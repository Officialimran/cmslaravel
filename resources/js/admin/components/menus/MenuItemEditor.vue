<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import { validateImageFile } from '@admin/lib/files';
import { titleCase } from '@admin/lib/format';
import type { BuilderItem } from '@admin/lib/menuTree';
import { useToastStore } from '@admin/stores/toast';
import type { MenuBuilderOptions } from '@admin/types';

const props = defineProps<{
    /** Top-level items can become mega menus; nested ones cannot. */
    isTopLevel: boolean;
    /** The item is a column of a mega menu (its parent is one). */
    isMegaColumn: boolean;
    /** Validation errors of this item, keyed by field name. */
    errors: Record<string, string>;
    /** Icon catalogue: name → SVG path data. */
    icons: Record<string, string>;
    options: MenuBuilderOptions;
}>();

defineEmits<{ remove: [] }>();

/**
 * The edited item. Its fields are bound directly: the object is the reactive
 * entry of the builder's item list, so edits show up there without events.
 */
const item = defineModel<BuilderItem>({ required: true });

const MAX_IMAGE_MB = 5;
const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

const toast = useToastStore();
const imageInput = ref<HTMLInputElement | null>(null);
/** Non-navigating request (session cookie + CSRF) to the panel's menu-image endpoint. */
const imageUpload = useHttp<{ image: File | null }, { data: { path: string; url: string } }>({ image: null });
const uploadingImage = computed(() => imageUpload.processing);
const acceptedImageTypes = IMAGE_TYPES.join(',');

const visibilityLabels: Record<string, string> = { all: 'All devices', desktop: 'Desktop only', mobile: 'Mobile only' };
const styleLabels: Record<string, string> = { link: 'Link', button: 'Button (call to action)' };

const visibilityOptions = computed(() => props.options.visibilities.map((value) => ({ value, label: visibilityLabels[value] ?? titleCase(value) })));
const styleOptions = computed(() => props.options.styles.map((value) => ({ value, label: styleLabels[value] ?? titleCase(value) })));
const columnOptions = computed(() => {
    const { min, max } = props.options.megaColumns;

    return Array.from({ length: max - min + 1 }, (_, i) => ({ value: min + i, label: `${min + i} columns` }));
});

const opensInNewTab = computed({
    get: () => item.value.target === '_blank',
    set: (checked: boolean) => (item.value.target = checked ? '_blank' : '_self'),
});

const sourceLabel = computed(() => {
    switch (item.value.type) {
        case 'post':
            return 'Post';
        case 'category':
            return 'Category';
        case 'heading':
            return 'Heading';
        default:
            return 'Custom link';
    }
});

async function onImageSelected(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) {
        return;
    }

    const problem = validateImageFile(file, MAX_IMAGE_MB, IMAGE_TYPES);

    if (problem) {
        toast.error(problem);

        return;
    }

    imageUpload.image = file;

    try {
        const response = await imageUpload.post('/admin/media/menu-images');
        item.value.image_path = response.data.path;
        item.value.image_url = response.data.url;
    } catch {
        toast.error(imageUpload.errors.image ?? 'The image could not be uploaded.');
    } finally {
        imageUpload.reset();
    }
}

function removeImage(): void {
    item.value.image_path = null;
    item.value.image_url = null;
}
</script>

<template>
    <div class="space-y-4 border-t border-slate-200 bg-slate-50/60 p-4">
        <div
            v-if="item.reference && !item.reference.is_public"
            class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"
            role="status"
        >
            <template v-if="item.reference.exists">
                This {{ item.type }} is not public yet, so the item (and its submenu) is hidden on the website until it is.
            </template>
            <template v-else>The linked {{ item.type }} was deleted. Remove this item or it stays hidden on the website.</template>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <FormInput v-model="item.label" label="Navigation label" :error="errors.label" required />

            <FormInput
                v-if="item.type === 'custom'"
                v-model="item.url"
                label="URL"
                placeholder="https://example.com or /about"
                hint="A web address, a site path (/about), an anchor (#contact), or mailto:/tel:."
                :error="errors.url"
                required
            />
            <div v-else>
                <span class="form-label">{{ sourceLabel }}</span>
                <p class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-600">
                    <template v-if="item.type === 'heading'">No link — a label that groups the items beneath it.</template>
                    <template v-else>{{ item.reference?.title ?? 'Unavailable' }}</template>
                </p>
                <p v-if="errors.reference_id" class="form-error">{{ errors.reference_id }}</p>
                <p v-else-if="item.type !== 'heading'" class="mt-1 text-xs text-slate-500">The link follows this {{ item.type }} when its address changes.</p>
            </div>
        </div>

        <FormTextarea
            v-model="item.description"
            label="Description"
            :rows="2"
            :error="errors.description"
            hint="Short supporting text shown under the label in dropdowns and mega menus."
        />

        <div v-if="isTopLevel" class="rounded-lg border border-indigo-100 bg-indigo-50/50 p-3">
            <div class="grid items-start gap-4 sm:grid-cols-2">
                <FormCheckbox
                    v-model="item.is_mega"
                    label="Display as mega menu"
                    description="A full-width panel: each direct child becomes a column and its children are the links."
                />
                <FormSelect v-if="item.is_mega" v-model="item.mega_columns" label="Columns" :options="columnOptions" :error="errors.mega_columns" />
            </div>
        </div>
        <p v-else-if="isMegaColumn" class="rounded-lg border border-indigo-100 bg-indigo-50/50 px-3 py-2 text-sm text-indigo-900">
            This item is a mega menu column: its label is the column title, its image and description appear above the links nested under it.
        </p>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <span class="form-label">Icon</span>
                <div class="flex flex-wrap gap-1 rounded-lg border border-slate-200 bg-white p-2" role="radiogroup" aria-label="Icon">
                    <button
                        type="button"
                        role="radio"
                        :aria-checked="item.icon === null"
                        :class="[
                            'flex h-8 items-center rounded-md px-2 text-xs font-medium',
                            item.icon === null ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100',
                        ]"
                        @click="item.icon = null"
                    >
                        None
                    </button>
                    <button
                        v-for="(path, name) in icons"
                        :key="name"
                        type="button"
                        role="radio"
                        :aria-checked="item.icon === name"
                        :aria-label="titleCase(String(name))"
                        :title="titleCase(String(name))"
                        :class="[
                            'flex size-8 items-center justify-center rounded-md',
                            item.icon === name ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100',
                        ]"
                        @click="item.icon = String(name)"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" class="size-5">
                            <path stroke-linecap="round" stroke-linejoin="round" :d="path" />
                        </svg>
                    </button>
                </div>
                <p v-if="errors.icon" class="form-error">{{ errors.icon }}</p>
            </div>

            <div>
                <span class="form-label">Image</span>
                <div class="flex items-center gap-3 rounded-lg border border-slate-200 bg-white p-2">
                    <img v-if="item.image_url" :src="item.image_url" alt="Menu item image" class="h-16 w-28 rounded-md object-cover" />
                    <div v-else class="flex h-16 w-28 items-center justify-center rounded-md bg-slate-100 text-xs text-slate-400">No image</div>
                    <div class="flex flex-col items-start gap-1">
                        <AppButton variant="secondary" size="sm" :loading="uploadingImage" @click="imageInput?.click()">
                            {{ item.image_url ? 'Replace' : 'Upload' }}
                        </AppButton>
                        <AppButton v-if="item.image_url" variant="ghost" size="sm" class="text-rose-600 hover:text-rose-700" @click="removeImage">
                            Remove
                        </AppButton>
                    </div>
                </div>
                <input ref="imageInput" type="file" class="sr-only" :accept="acceptedImageTypes" aria-label="Menu item image" @change="onImageSelected" />
                <p v-if="errors.image_path" class="form-error">{{ errors.image_path }}</p>
                <p v-else class="mt-1 text-xs text-slate-500">Shown above a mega menu column. JPG, PNG, WebP or GIF · up to {{ MAX_IMAGE_MB }} MB.</p>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <FormInput v-model="item.badge" label="Badge" placeholder="New" :error="errors.badge" hint="A small highlight next to the label." />
            <FormSelect v-model="item.style" label="Style" :options="styleOptions" :error="errors.style" />
            <FormSelect v-model="item.visibility" label="Show on" :options="visibilityOptions" :error="errors.visibility" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <FormInput
                v-model="item.css_class"
                label="CSS classes"
                placeholder="font-semibold"
                :error="errors.css_class"
                hint="Optional classes added to the link, for theme-specific styling."
            />
            <FormInput
                v-if="item.type !== 'heading'"
                v-model="item.rel"
                label="Link relationship (rel)"
                placeholder="nofollow"
                :error="errors.rel"
                hint="Lower-case words such as nofollow or sponsored."
            />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap gap-x-8 gap-y-3">
                <FormCheckbox v-if="item.type !== 'heading'" v-model="opensInNewTab" label="Open in a new tab" />
                <FormCheckbox v-model="item.is_active" label="Visible" description="Untick to hide this item and its submenu." />
            </div>
            <AppButton variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="$emit('remove')">Remove</AppButton>
        </div>
    </div>
</template>
