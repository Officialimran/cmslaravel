<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import MediaPreview from './MediaPreview.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import { errorMessage, type MediaLibrary } from '@admin/composables/useMediaLibrary';
import { usePermissions } from '@admin/composables/usePermissions';
import { ApiError } from '@admin/lib/api';
import { formatDateTime } from '@admin/lib/format';
import { copyText, folderOptions, formatFileSize } from '@admin/lib/media';
import { useConfirmStore } from '@admin/stores/confirm';
import { useToastStore } from '@admin/stores/toast';
import type { MediaFile } from '@admin/types';

/**
 * Preview and details of one file: rename, copy or customise its URL, move it
 * to another folder and delete it. Open while `file` is set.
 */
const props = defineProps<{
    library: MediaLibrary;
    /** Offer a "Select file" action (media picker). */
    selectable?: boolean;
}>();

const emit = defineEmits<{ select: [file: MediaFile] }>();

const file = defineModel<MediaFile | null>('file', { required: true });

const { can } = usePermissions();
const toast = useToastStore();
const confirm = useConfirmStore();

const open = computed({
    get: () => file.value !== null,
    set: (value: boolean) => {
        if (!value) {
            file.value = null;
        }
    },
});

const name = ref('');
const urlPath = ref('');
const editingUrl = ref(false);
const saving = ref<'name' | 'url' | 'folder' | 'delete' | null>(null);
const errors = reactive<{ name?: string; path?: string; folder_id?: string }>({});

const canUpdate = computed(() => can('media.update'));
const folders = computed(() => folderOptions(props.library.folders));

/** Everything in the URL before the editable path, e.g. "https://example.com/storage/media/". */
const urlPrefix = computed(() => {
    const current = file.value;

    return current ? current.url.slice(0, current.url.length - `${current.url_path}.${current.extension}`.length) : '';
});

function resetDrafts(current: MediaFile | null): void {
    name.value = current?.name ?? '';
    urlPath.value = current?.url_path ?? '';
    editingUrl.value = false;
    errors.name = errors.path = errors.folder_id = undefined;
}

watch(() => file.value?.id, () => resetDrafts(file.value), { immediate: true });

/** Send one change; on a validation failure show the field's message, otherwise a toast. */
async function save(action: 'name' | 'url' | 'folder', changes: Parameters<MediaLibrary['updateFile']>[1], successMessage: string): Promise<boolean> {
    const current = file.value;

    if (!current || saving.value) {
        return false;
    }

    saving.value = action;
    errors.name = errors.path = errors.folder_id = undefined;

    try {
        file.value = await props.library.updateFile(current, changes);
        toast.success(successMessage);

        return true;
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.name = error.first('name');
            errors.path = error.first('path');
            errors.folder_id = error.first('folder_id');
        } else {
            toast.error(errorMessage(error));
        }

        return false;
    } finally {
        saving.value = null;
    }
}

async function saveName(): Promise<void> {
    await save('name', { name: name.value.trim() }, 'File renamed.');
}

async function saveUrl(): Promise<void> {
    if (await save('url', { path: urlPath.value }, 'File URL updated.')) {
        resetDrafts(file.value);
    }
}

async function move(folderId: number | null): Promise<void> {
    await save('folder', { folder_id: folderId }, 'File moved.');
}

async function copyUrl(): Promise<void> {
    if (file.value && (await copyText(file.value.url))) {
        toast.success('URL copied to the clipboard.');
    } else {
        toast.error('The URL could not be copied. Select it and copy it manually.');
    }
}

async function remove(): Promise<void> {
    const current = file.value;

    if (!current || !(await confirm.ask({ title: 'Delete file', message: `Delete "${current.name}"? Links to this file on the website will stop working.`, confirmLabel: 'Delete' }))) {
        return;
    }

    saving.value = 'delete';

    try {
        await props.library.deleteFile(current);
        toast.success('File deleted.');
        file.value = null;
    } catch (error) {
        toast.error(errorMessage(error));
    } finally {
        saving.value = null;
    }
}
</script>

<template>
    <AppModal v-model:open="open" :title="file?.name ?? 'File'" size="xl">
        <div v-if="file" class="grid gap-6 lg:grid-cols-5">
            <div class="flex min-h-64 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-100 lg:col-span-3">
                <MediaPreview :file="file" />
            </div>

            <div class="min-w-0 space-y-5 lg:col-span-2">
                <form class="flex items-start gap-2" novalidate @submit.prevent="saveName">
                    <FormInput v-model="name" label="Name" class="min-w-0 flex-1" :error="errors.name" :disabled="!canUpdate" />
                    <AppButton
                        v-if="canUpdate"
                        type="submit"
                        variant="secondary"
                        class="mt-6"
                        :loading="saving === 'name'"
                        :disabled="name.trim() === '' || name.trim() === file.name"
                    >
                        Rename
                    </AppButton>
                </form>

                <div>
                    <span class="form-label">File URL</span>

                    <template v-if="!editingUrl">
                        <div class="flex gap-2">
                            <input
                                type="text"
                                readonly
                                :value="file.url"
                                class="form-control min-w-0 flex-1 bg-slate-50 font-mono text-xs"
                                aria-label="File URL"
                                @focus="($event.target as HTMLInputElement).select()"
                            />
                            <AppButton variant="secondary" icon="copy" @click="copyUrl">Copy</AppButton>
                        </div>
                        <button v-if="canUpdate" type="button" class="mt-1.5 text-xs font-medium text-indigo-600 hover:text-indigo-500" @click="editingUrl = true">
                            Edit URL
                        </button>
                    </template>

                    <form v-else novalidate @submit.prevent="saveUrl">
                        <p class="mb-1 font-mono text-xs break-all text-slate-500">{{ urlPrefix }}</p>
                        <div class="flex items-center gap-1.5">
                            <input
                                v-model="urlPath"
                                type="text"
                                spellcheck="false"
                                autocapitalize="off"
                                :aria-invalid="!!errors.path"
                                :class="['form-control min-w-0 flex-1 font-mono text-xs', { 'form-control-error': errors.path }]"
                                aria-label="URL path"
                            />
                            <span class="font-mono text-xs text-slate-500">.{{ file.extension }}</span>
                        </div>
                        <p v-if="errors.path" class="form-error">{{ errors.path }}</p>
                        <p v-else class="mt-1 text-xs text-slate-500">Lowercase letters, numbers, hyphens and underscores; use “/” for folders.</p>
                        <p class="mt-2 flex gap-1.5 rounded-md bg-amber-50 p-2 text-xs text-amber-800">
                            <AppIcon name="alert" />
                            Changing the URL breaks existing links to this file, including images already placed in posts.
                        </p>
                        <div class="mt-2 flex gap-2">
                            <AppButton type="submit" size="sm" :loading="saving === 'url'" :disabled="urlPath.trim() === '' || urlPath === file.url_path">
                                Save URL
                            </AppButton>
                            <AppButton variant="secondary" size="sm" @click="resetDrafts(file)">Cancel</AppButton>
                        </div>
                    </form>
                </div>

                <FormSelect
                    v-if="canUpdate"
                    :model-value="file.folder_id"
                    label="Folder"
                    placeholder="Media Library (no folder)"
                    :options="folders"
                    :error="errors.folder_id"
                    :disabled="saving === 'folder'"
                    @update:model-value="move($event ?? null)"
                />

                <dl class="grid grid-cols-3 gap-x-3 gap-y-2 border-t border-slate-200 pt-4 text-sm">
                    <dt class="text-slate-500">Type</dt>
                    <dd class="col-span-2 text-slate-900">{{ file.type_label }} (.{{ file.extension }})</dd>
                    <dt class="text-slate-500">Size</dt>
                    <dd class="col-span-2 text-slate-900">{{ formatFileSize(file.size) }}</dd>
                    <template v-if="file.width && file.height">
                        <dt class="text-slate-500">Dimensions</dt>
                        <dd class="col-span-2 text-slate-900">{{ file.width }} × {{ file.height }} px</dd>
                    </template>
                    <template v-if="!canUpdate">
                        <dt class="text-slate-500">Folder</dt>
                        <dd class="col-span-2 text-slate-900">{{ file.folder?.name ?? 'Media Library' }}</dd>
                    </template>
                    <dt class="text-slate-500">Uploaded</dt>
                    <dd class="col-span-2 text-slate-900">
                        {{ formatDateTime(file.created_at) }}<template v-if="file.uploaded_by"> by {{ file.uploaded_by.name }}</template>
                    </dd>
                    <dt class="text-slate-500">Filename</dt>
                    <dd class="col-span-2 break-all text-slate-900">{{ file.filename }}</dd>
                </dl>

                <div class="flex flex-wrap gap-2">
                    <a :href="file.url" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50">
                        <AppIcon name="external" />
                        Open in new tab
                    </a>
                    <a :href="file.url" :download="file.filename" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50">
                        <AppIcon name="download" />
                        Download
                    </a>
                </div>
            </div>
        </div>

        <template #footer>
            <AppButton v-if="can('media.delete')" variant="danger" icon="trash" class="mr-auto" :loading="saving === 'delete'" @click="remove">Delete</AppButton>
            <AppButton variant="secondary" @click="open = false">Close</AppButton>
            <AppButton v-if="selectable && file" icon="check" @click="emit('select', file)">Select file</AppButton>
        </template>
    </AppModal>
</template>
