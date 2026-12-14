<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { IMAGE_TYPES, validateImageFile } from '@admin/lib/files';

const props = withDefaults(
    defineProps<{
        /** Accessible name, e.g. "Facebook icon". */
        label: string;
        /** URL of the icon already saved on the server. */
        currentUrl?: string | null;
        /** Shown when there is no icon (e.g. the platform's initial). */
        fallback: string;
        maxSizeMb?: number;
        disabled?: boolean;
    }>(),
    { currentUrl: null, maxSizeMb: 0.5, disabled: false },
);

/** The newly selected file (null = keep the current icon). */
const file = defineModel<File | null>('file', { default: null });
/** True when the admin asked to remove the current icon. */
const removed = defineModel<boolean>('removed', { default: false });

const emit = defineEmits<{ invalid: [message: string | null] }>();

const input = ref<HTMLInputElement | null>(null);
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

const displayedUrl = computed(() => previewUrl.value ?? (removed.value ? null : props.currentUrl));

function onChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    const selected = target.files?.[0];
    target.value = '';

    if (!selected) {
        return;
    }

    const error = validateImageFile(selected, props.maxSizeMb);
    emit('invalid', error);

    if (!error) {
        file.value = selected;
        removed.value = false;
    }
}

function clear(): void {
    file.value = null;
    removed.value = Boolean(props.currentUrl);
    emit('invalid', null);
}
</script>

<template>
    <div class="relative size-11 shrink-0">
        <button
            type="button"
            :disabled="disabled"
            :title="displayedUrl ? `Replace ${label.toLowerCase()}` : `Upload ${label.toLowerCase()}`"
            :aria-label="displayedUrl ? `Replace ${label.toLowerCase()}` : `Upload ${label.toLowerCase()}`"
            class="flex size-full items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 text-sm font-semibold text-slate-500 uppercase transition hover:border-indigo-400 hover:text-indigo-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:cursor-not-allowed disabled:hover:border-slate-200"
            @click="input?.click()"
        >
            <img v-if="displayedUrl" :src="displayedUrl" alt="" class="size-full object-contain p-1.5" />
            <span v-else aria-hidden="true">{{ fallback }}</span>
        </button>

        <button
            v-if="displayedUrl && !disabled"
            type="button"
            :aria-label="`Remove ${label.toLowerCase()}`"
            class="absolute -top-1.5 -right-1.5 flex size-5 items-center justify-center rounded-full bg-rose-600 text-xs leading-none text-white shadow ring-2 ring-white hover:bg-rose-500"
            @click="clear"
        >
            &times;
        </button>

        <input ref="input" type="file" class="sr-only" tabindex="-1" :accept="IMAGE_TYPES.join(',')" @change="onChange" />
    </div>
</template>
