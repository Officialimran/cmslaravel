<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import AppIcon from './AppIcon.vue';
import { IMAGE_TYPES, validateImageFile } from '@admin/lib/files';

const props = withDefaults(
    defineProps<{
        label: string;
        /** URL of the image already saved on the server. */
        currentUrl?: string | null;
        hint?: string;
        error?: string;
        maxSizeMb?: number;
        /** Tailwind aspect-ratio class for the preview box. */
        aspect?: string;
        /** Accepted MIME types (checked client-side; the server validates again). */
        types?: readonly string[];
        /** "contain" shows the whole image (logos, icons) instead of filling the box. */
        fit?: 'cover' | 'contain';
    }>(),
    { currentUrl: null, maxSizeMb: 2, aspect: 'aspect-video', types: () => IMAGE_TYPES, fit: 'cover' },
);

/** The newly selected file (null = keep the current image). */
const file = defineModel<File | null>('file', { default: null });
/** True when the admin asked to remove the current image. */
const removed = defineModel<boolean>('removed', { default: false });

const id = useId();
const input = ref<HTMLInputElement | null>(null);
const localError = ref<string | null>(null);
const dragging = ref(false);
const previewUrl = ref<string | null>(null);

watch(
    file,
    (selected) => {
        if (previewUrl.value) {
            URL.revokeObjectURL(previewUrl.value);
        }
        previewUrl.value = selected ? URL.createObjectURL(selected) : null;
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
});

const TYPE_NAMES: Record<string, string> = { 'image/jpeg': 'JPG', 'image/webp': 'WebP', 'image/x-icon': 'ICO', 'image/vnd.microsoft.icon': 'ICO' };

/** "JPG, PNG or WebP" from the accepted MIME types. */
const typeList = computed(() => {
    const names = props.types.map((type) => TYPE_NAMES[type] ?? type.replace('image/', '').toUpperCase());
    const unique = [...new Set(names)];

    return unique.length > 1 ? `${unique.slice(0, -1).join(', ')} or ${unique.at(-1)}` : (unique[0] ?? '');
});

const displayedUrl = computed(() => previewUrl.value ?? (removed.value ? null : props.currentUrl));

function select(selected: File | undefined): void {
    if (!selected) {
        return;
    }

    localError.value = validateImageFile(selected, props.maxSizeMb, props.types);

    if (!localError.value) {
        file.value = selected;
        removed.value = false;
    }
}

function onChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    select(target.files?.[0]);
    target.value = '';
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    select(event.dataTransfer?.files[0]);
}

function clear(): void {
    file.value = null;
    removed.value = Boolean(props.currentUrl);
    localError.value = null;
}
</script>

<template>
    <div>
        <span class="form-label">{{ label }}</span>

        <div
            :class="[
                'relative overflow-hidden rounded-lg border-2 border-dashed transition',
                aspect,
                dragging ? 'border-indigo-400 bg-indigo-50' : 'border-slate-300 bg-slate-50',
                { 'border-rose-400': error || localError },
            ]"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <img v-if="displayedUrl" :src="displayedUrl" :alt="`${label} preview`" :class="['size-full', fit === 'contain' ? 'object-contain p-4' : 'object-cover']" />

            <label
                v-else
                :for="id"
                class="flex size-full cursor-pointer flex-col items-center justify-center gap-1 p-4 text-center text-sm text-slate-500 hover:text-indigo-600"
            >
                <AppIcon name="plus" />
                <span class="font-medium">Upload or drop an image</span>
                <span class="text-xs">{{ typeList }} · up to {{ maxSizeMb }} MB</span>
            </label>

            <div v-if="displayedUrl" class="absolute inset-x-0 bottom-0 flex justify-end gap-2 bg-gradient-to-t from-slate-900/70 p-2">
                <button type="button" class="rounded-md bg-white/90 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-white" @click="input?.click()">
                    Replace
                </button>
                <button type="button" class="rounded-md bg-rose-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-rose-500" @click="clear">
                    Remove
                </button>
            </div>
        </div>

        <input :id="id" ref="input" type="file" class="sr-only" :accept="types.join(',')" @change="onChange" />

        <p v-if="localError || error" class="form-error">{{ localError ?? error }}</p>
        <p v-else-if="hint" class="mt-1 text-xs text-slate-500">{{ hint }}</p>
    </div>
</template>
