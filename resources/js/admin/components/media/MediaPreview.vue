<script setup lang="ts">
import { ref, watch } from 'vue';
import MediaThumbnail from './MediaThumbnail.vue';
import { parseCsv } from '@admin/lib/media';
import type { MediaFile } from '@admin/types';

/**
 * Inline preview of a file: images, videos and PDFs are shown by the browser
 * itself, CSV files as a table of their first rows. Office documents have no
 * in-browser viewer, so they show their type tile with a hint to open the file.
 */
const props = defineProps<{ file: MediaFile }>();

const CSV_PREVIEW_ROWS = 50;
const CSV_PREVIEW_MAX_BYTES = 2 * 1024 * 1024;

const csvRows = ref<string[][] | null>(null);
const csvFailed = ref(false);

watch(
    () => props.file.url,
    async (url) => {
        csvRows.value = null;
        csvFailed.value = false;

        if (props.file.extension !== 'csv' || props.file.size > CSV_PREVIEW_MAX_BYTES) {
            return;
        }

        try {
            const response = await fetch(url);

            if (!response.ok) {
                throw new Error(`Unexpected status ${response.status}`);
            }

            const rows = parseCsv(await response.text(), CSV_PREVIEW_ROWS + 1);

            // Ignore the result when another file was opened while this one was loading.
            if (url === props.file.url) {
                csvRows.value = rows;
            }
        } catch {
            csvFailed.value = true;
        }
    },
    { immediate: true },
);
</script>

<template>
    <img v-if="file.type === 'image'" :src="file.url" :alt="file.name" class="max-h-[70vh] max-w-full object-contain" />

    <video v-else-if="file.type === 'video'" :src="file.url" controls preload="metadata" class="max-h-[70vh] w-full bg-black">
        Your browser cannot play this video.
    </video>

    <iframe v-else-if="file.type === 'pdf'" :src="file.url" :title="`Preview of ${file.name}`" class="h-[70vh] w-full bg-white" />

    <div v-else-if="csvRows && csvRows.length > 0" class="max-h-[70vh] w-full self-start overflow-auto bg-white">
        <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
            <thead class="sticky top-0 bg-slate-50">
                <tr>
                    <th v-for="(cell, index) in csvRows[0]" :key="index" class="px-3 py-2 font-semibold whitespace-nowrap text-slate-700">{{ cell }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="(row, rowIndex) in csvRows.slice(1, CSV_PREVIEW_ROWS + 1)" :key="rowIndex">
                    <td v-for="(cell, index) in row" :key="index" class="px-3 py-1.5 whitespace-nowrap text-slate-600">{{ cell }}</td>
                </tr>
            </tbody>
        </table>
        <p v-if="csvRows.length > CSV_PREVIEW_ROWS" class="border-t border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-500">
            Showing the first {{ CSV_PREVIEW_ROWS }} rows. Open the file to see everything.
        </p>
    </div>

    <div v-else class="flex flex-col items-center gap-4 p-10 text-center">
        <div class="size-28 overflow-hidden rounded-xl border border-slate-200">
            <MediaThumbnail :file="file" />
        </div>
        <p class="max-w-xs text-sm text-slate-500">
            <template v-if="file.extension === 'csv' && !csvFailed && file.size <= CSV_PREVIEW_MAX_BYTES">Loading preview…</template>
            <template v-else>{{ file.type_label }} files cannot be previewed here. Open or download the file to view it.</template>
        </p>
    </div>
</template>
