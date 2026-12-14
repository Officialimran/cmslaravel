<script setup lang="ts">
import MediaBrowser from './MediaBrowser.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import type { MediaFile, MediaTypeKey } from '@admin/types';

/**
 * Pick a file from the Media Library (uploading a new one if needed) from any form:
 *
 *     <MediaPickerModal v-model:open="pickerOpen" type="image" @select="(file) => (form.image_url = file.url)" />
 *
 * Emits `select` with the chosen file and closes. Requires the media.view permission.
 */
withDefaults(
    defineProps<{
        title?: string;
        /** Only offer (and accept uploads of) one file type. */
        type?: MediaTypeKey;
    }>(),
    { title: 'Select from the Media Library' },
);

const emit = defineEmits<{ select: [file: MediaFile] }>();

const open = defineModel<boolean>('open', { required: true });

function onSelect(file: MediaFile): void {
    open.value = false;
    emit('select', file);
}
</script>

<template>
    <AppModal v-model:open="open" :title="title" size="xl">
        <!-- Mounted only while open, so the library is loaded on demand and starts fresh each time. -->
        <MediaBrowser v-if="open" selectable :type="type" @select="onSelect" />
    </AppModal>
</template>
