<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import { validateImageFile } from '@admin/lib/files';

/**
 * Product gallery: existing images can be marked for removal, new images are queued as files
 * and uploaded with the form.
 */
const props = withDefaults(defineProps<{ existing: { id: number; url: string }[]; max: number; maxSizeMb?: number; error?: string }>(), { maxSizeMb: 3 });

const files = defineModel<File[]>('files', { default: () => [] });
const removedIds = defineModel<number[]>('removedIds', { default: () => [] });

const localError = ref<string | null>(null);
const previews = ref<{ file: File; url: string }[]>([]);

watch(
    files,
    (selected) => {
        previews.value.forEach((preview) => URL.revokeObjectURL(preview.url));
        previews.value = selected.map((file) => ({ file, url: URL.createObjectURL(file) }));
    },
    { immediate: true },
);

onBeforeUnmount(() => previews.value.forEach((preview) => URL.revokeObjectURL(preview.url)));

const kept = computed(() => props.existing.filter((image) => !removedIds.value.includes(image.id)));
const remaining = computed(() => props.max - kept.value.length - files.value.length);

function onChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const selected = Array.from(input.files ?? []);
    input.value = '';
    localError.value = null;

    const accepted: File[] = [];

    for (const file of selected) {
        const problem = validateImageFile(file, props.maxSizeMb);

        if (problem) {
            localError.value = `${file.name}: ${problem}`;
        } else if (accepted.length < remaining.value) {
            accepted.push(file);
        } else {
            localError.value = `A product can have at most ${props.max} gallery images.`;
        }
    }

    files.value = [...files.value, ...accepted];
}

function toggleExisting(id: number): void {
    removedIds.value = removedIds.value.includes(id) ? removedIds.value.filter((removed) => removed !== id) : [...removedIds.value, id];
}

function removeNew(file: File): void {
    files.value = files.value.filter((selected) => selected !== file);
}
</script>

<template>
    <div>
        <div class="grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6">
            <div v-for="image in existing" :key="image.id" class="group relative aspect-square overflow-hidden rounded-lg border border-slate-200">
                <img :src="image.url" alt="" class="size-full object-cover" :class="{ 'opacity-30 grayscale': removedIds.includes(image.id) }" />
                <button
                    type="button"
                    class="absolute top-1 right-1 rounded-md bg-white/90 p-1 text-slate-700 shadow hover:text-rose-600"
                    :aria-label="removedIds.includes(image.id) ? 'Keep image' : 'Remove image'"
                    @click="toggleExisting(image.id)"
                >
                    <AppIcon :name="removedIds.includes(image.id) ? 'plus' : 'trash'" class="size-4" />
                </button>
                <span v-if="removedIds.includes(image.id)" class="absolute inset-x-0 bottom-0 bg-rose-600 py-0.5 text-center text-[10px] font-medium text-white">Will be removed</span>
            </div>
            <div v-for="preview in previews" :key="preview.url" class="relative aspect-square overflow-hidden rounded-lg border-2 border-dashed border-indigo-300">
                <img :src="preview.url" alt="" class="size-full object-cover" />
                <button type="button" class="absolute top-1 right-1 rounded-md bg-white/90 p-1 text-slate-700 shadow hover:text-rose-600" aria-label="Remove new image" @click="removeNew(preview.file)">
                    <AppIcon name="x" class="size-4" />
                </button>
                <span class="absolute inset-x-0 bottom-0 bg-indigo-600 py-0.5 text-center text-[10px] font-medium text-white">New</span>
            </div>
            <label
                v-if="remaining > 0"
                class="flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed border-slate-300 text-slate-500 hover:border-indigo-400 hover:text-indigo-600"
            >
                <AppIcon name="upload" class="size-5" />
                <span class="text-xs font-medium">Add images</span>
                <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" multiple @change="onChange" />
            </label>
        </div>
        <p v-if="localError || error" class="form-error">{{ localError ?? error }}</p>
        <p v-else class="mt-2 text-xs text-slate-500">JPG, PNG or WebP, up to {{ maxSizeMb }} MB each. {{ Math.max(0, remaining) }} of {{ max }} slots left.</p>
    </div>
</template>
