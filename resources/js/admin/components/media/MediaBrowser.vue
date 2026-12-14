<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import MediaFileDetails from './MediaFileDetails.vue';
import MediaFolderTree from './MediaFolderTree.vue';
import MediaThumbnail from './MediaThumbnail.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import { errorMessage, useMediaLibrary } from '@admin/composables/useMediaLibrary';
import { usePermissions } from '@admin/composables/usePermissions';
import { ApiError } from '@admin/lib/api';
import { formatDate } from '@admin/lib/format';
import { copyText, descendantFolderIds, folderOptions, folderTrail, formatFileSize, MEDIA_TYPES } from '@admin/lib/media';
import { useConfirmStore } from '@admin/stores/confirm';
import { useToastStore } from '@admin/stores/toast';
import type { MediaFile, MediaFolder, MediaTypeKey } from '@admin/types';

/**
 * The Media Library browser: folders, search, upload, grid/list views and the
 * file details modal. Self-contained (it talks to the JSON endpoints itself),
 * so it works as a full page and inside the media picker of any form.
 */
const props = defineProps<{
    /** Picker mode: files get a "Select file" action that emits `select`. */
    selectable?: boolean;
    /** Limit the browser (and its uploads) to one file type, e.g. "image". */
    type?: MediaTypeKey;
}>();

const emit = defineEmits<{ select: [file: MediaFile] }>();

const VIEW_STORAGE_KEY = 'media-library:view';

const { can } = usePermissions();
const toast = useToastStore();
const confirm = useConfirmStore();
const library = useMediaLibrary({ lockedType: props.type });

const view = ref<'grid' | 'list'>(localStorage.getItem(VIEW_STORAGE_KEY) === 'list' ? 'list' : 'grid');
watch(view, (value) => localStorage.setItem(VIEW_STORAGE_KEY, value));

const activeFile = ref<MediaFile | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);

const canUpload = computed(() => can('media.create'));
const canUpdate = computed(() => can('media.update'));
const canDelete = computed(() => can('media.delete'));
/** Multi-select is for managing files; the picker selects exactly one. */
const canBulkSelect = computed(() => !props.selectable && (canUpdate.value || canDelete.value));

const trail = computed(() => folderTrail(library.folders, library.folderId));
const subfolders = computed(() => library.folders.filter((folder) => folder.parent_id === library.folderId));
const typeOptions = computed(() => library.uploadRules.map((rule) => ({ value: rule.type, label: MEDIA_TYPES[rule.type].plural })));
const acceptedExtensions = computed(() => library.uploadRules.flatMap((rule) => rule.extensions.map((extension) => `.${extension}`)).join(','));
const isEmpty = computed(() => !library.loading && !library.loadError && library.files.length === 0);

/*
 * Selection (bulk move / delete)
 */

const selectedIds = ref(new Set<number>());
const selectedFiles = computed(() => library.files.filter((file) => selectedIds.value.has(file.id)));
const allSelected = computed(() => library.files.length > 0 && selectedFiles.value.length === library.files.length);

// The selection only ever refers to files that are on screen.
watch(
    () => library.files,
    (files) => {
        const visible = new Set(files.map((file) => file.id));
        selectedIds.value = new Set([...selectedIds.value].filter((id) => visible.has(id)));
    },
);

function toggleSelected(file: MediaFile): void {
    const next = new Set(selectedIds.value);

    if (!next.delete(file.id)) {
        next.add(file.id);
    }

    selectedIds.value = next;
}

function toggleAll(): void {
    selectedIds.value = allSelected.value ? new Set() : new Set(library.files.map((file) => file.id));
}

const moveOpen = ref(false);
const moveTarget = ref<number | null>(null);
const bulkBusy = ref(false);

function openMove(): void {
    moveTarget.value = library.folderId;
    moveOpen.value = true;
}

function reportBulk(done: string, total: number, failed: number): void {
    if (failed === 0) {
        toast.success(`${total} ${total === 1 ? 'file' : 'files'} ${done}.`);
    } else {
        toast.error(`${failed} of ${total} files could not be ${done}.`);
    }
}

async function moveSelected(): Promise<void> {
    const targets = selectedFiles.value;
    bulkBusy.value = true;

    const failed = await library.moveFiles(targets, moveTarget.value);

    bulkBusy.value = false;
    moveOpen.value = false;
    reportBulk('moved', targets.length, failed);
}

async function deleteSelected(): Promise<void> {
    const targets = selectedFiles.value;
    const label = targets.length === 1 ? `"${targets[0]?.name}"` : `${targets.length} files`;

    if (!(await confirm.ask({ title: 'Delete files', message: `Delete ${label}? Links to deleted files on the website will stop working.`, confirmLabel: 'Delete' }))) {
        return;
    }

    bulkBusy.value = true;
    const failed = await library.deleteFiles(targets);
    bulkBusy.value = false;
    reportBulk('deleted', targets.length, failed);
}

/*
 * Uploads (button and drag & drop)
 */

const dragDepth = ref(0);

function hasFiles(event: DragEvent): boolean {
    return canUpload.value && (event.dataTransfer?.types.includes('Files') ?? false);
}

function onDragEnter(event: DragEvent): void {
    if (hasFiles(event)) {
        dragDepth.value++;
    }
}

function onDragLeave(event: DragEvent): void {
    if (hasFiles(event)) {
        dragDepth.value = Math.max(0, dragDepth.value - 1);
    }
}

function onDrop(event: DragEvent): void {
    dragDepth.value = 0;

    if (hasFiles(event) && event.dataTransfer) {
        library.upload([...event.dataTransfer.files]);
    }
}

function onFilesChosen(event: Event): void {
    const input = event.target as HTMLInputElement;
    library.upload([...(input.files ?? [])]);
    input.value = '';
}

/*
 * Folders
 */

const folderModalOpen = ref(false);
const editingFolder = ref<MediaFolder | null>(null);
const folderForm = reactive({ name: '', parentId: null as number | null, saving: false, errors: {} as { name?: string; parent_id?: string } });

/** A folder cannot be moved into itself or its own subfolders. */
const parentOptions = computed(() => {
    const folder = editingFolder.value;

    return folderOptions(library.folders, folder ? descendantFolderIds(library.folders, folder.id).add(folder.id) : undefined);
});

function openFolderForm(folder: MediaFolder | null = null): void {
    editingFolder.value = folder;
    folderForm.name = folder?.name ?? '';
    folderForm.parentId = folder ? folder.parent_id : library.folderId;
    folderForm.errors = {};
    folderModalOpen.value = true;
}

async function saveFolder(): Promise<void> {
    folderForm.saving = true;
    folderForm.errors = {};

    try {
        if (editingFolder.value) {
            await library.updateFolder(editingFolder.value, folderForm.name.trim(), folderForm.parentId);
            toast.success('Folder updated.');
        } else {
            await library.createFolder(folderForm.name.trim(), folderForm.parentId);
            toast.success('Folder created.');
        }

        folderModalOpen.value = false;
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            folderForm.errors = { name: error.first('name'), parent_id: error.first('parent_id') };
        } else {
            toast.error(errorMessage(error));
        }
    } finally {
        folderForm.saving = false;
    }
}

async function removeFolder(folder: MediaFolder): Promise<void> {
    const destination = library.folders.find((candidate) => candidate.id === folder.parent_id)?.name ?? 'the Media Library';
    const message = `Delete the folder "${folder.name}" and its subfolders? No files are deleted: the files inside move to ${destination === 'the Media Library' ? destination : `"${destination}"`}.`;

    if (!(await confirm.ask({ title: 'Delete folder', message, confirmLabel: 'Delete folder' }))) {
        return;
    }

    try {
        await library.deleteFolder(folder);
        toast.success('Folder deleted.');
    } catch (error) {
        toast.error(errorMessage(error));
    }
}

async function copyUrl(file: MediaFile): Promise<void> {
    if (await copyText(file.url)) {
        toast.success('URL copied to the clipboard.');
    } else {
        toast.error('The URL could not be copied. Open the file to copy it manually.');
    }
}

function selectFile(file: MediaFile): void {
    activeFile.value = null;
    emit('select', file);
}
</script>

<template>
    <div
        class="card relative overflow-hidden"
        @dragenter.prevent="onDragEnter"
        @dragover.prevent
        @dragleave.prevent="onDragLeave"
        @drop.prevent="onDrop"
    >
        <!-- Toolbar -->
        <div class="flex flex-col gap-3 border-b border-slate-200 p-4 xl:flex-row xl:items-center">
            <div class="relative min-w-0 flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><AppIcon name="search" /></span>
                <input v-model="library.filters.search" type="search" placeholder="Search files by name…" class="form-control pl-10" aria-label="Search files by name" />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <select v-if="!type" v-model="library.filters.type" class="form-control w-auto" aria-label="File type">
                    <option value="">All types</option>
                    <option v-for="option in typeOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>

                <select v-model="library.filters.sort" class="form-control w-auto" aria-label="Sort files">
                    <option value="newest">Newest first</option>
                    <option value="oldest">Oldest first</option>
                    <option value="name">Name (A–Z)</option>
                    <option value="largest">Largest first</option>
                </select>

                <div class="flex overflow-hidden rounded-lg border border-slate-300 shadow-sm" role="group" aria-label="View">
                    <button
                        v-for="option in (['grid', 'list'] as const)"
                        :key="option"
                        type="button"
                        :aria-pressed="view === option"
                        :aria-label="`${option === 'grid' ? 'Grid' : 'List'} view`"
                        :title="`${option === 'grid' ? 'Grid' : 'List'} view`"
                        :class="['p-2 transition', view === option ? 'bg-indigo-50 text-indigo-700' : 'bg-white text-slate-500 hover:bg-slate-50']"
                        @click="view = option"
                    >
                        <AppIcon :name="option" />
                    </button>
                </div>

                <AppButton v-if="canUpload" variant="secondary" icon="folderPlus" @click="openFolderForm()">New folder</AppButton>
                <AppButton v-if="canUpload" icon="upload" @click="fileInput?.click()">Upload</AppButton>
            </div>
        </div>

        <div class="flex">
            <!-- Folder tree (large screens; smaller screens navigate with the breadcrumbs and folder tiles) -->
            <nav class="hidden w-60 shrink-0 border-r border-slate-200 p-3 lg:block" aria-label="Folders">
                <button
                    type="button"
                    :aria-current="library.folderId === null && !library.searching ? 'true' : undefined"
                    :class="[
                        'mb-0.5 flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm transition',
                        library.folderId === null ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-slate-700 hover:bg-slate-100',
                    ]"
                    @click="library.openFolder(null)"
                >
                    <AppIcon name="photo" />
                    <span class="flex-1">Media Library</span>
                    <span class="text-xs text-slate-400">{{ library.rootFilesCount }}</span>
                </button>
                <MediaFolderTree :folders="library.folders" :current-id="library.folderId" :depth="1" @select="library.openFolder" />
                <p class="mt-4 border-t border-slate-200 px-2 pt-3 text-xs text-slate-500">{{ library.totalFilesCount }} files in total</p>
            </nav>

            <div class="min-w-0 flex-1 space-y-4 p-4">
                <!-- Location -->
                <div class="flex flex-wrap items-center gap-1 text-sm">
                    <template v-if="library.searching">
                        <span class="text-slate-600">
                            Results for <span class="font-medium text-slate-900">“{{ library.filters.search.trim() }}”</span> in all folders
                        </span>
                        <button type="button" class="ml-2 text-xs font-medium text-indigo-600 hover:text-indigo-500" @click="library.filters.search = ''">Clear search</button>
                    </template>
                    <template v-else>
                        <button
                            type="button"
                            :class="['rounded px-1.5 py-0.5', trail.length === 0 ? 'font-semibold text-slate-900' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900']"
                            @click="library.openFolder(null)"
                        >
                            Media Library
                        </button>
                        <template v-for="(folder, index) in trail" :key="folder.id">
                            <AppIcon name="chevronRight" class="text-slate-300" />
                            <button
                                type="button"
                                :class="['max-w-48 truncate rounded px-1.5 py-0.5', index === trail.length - 1 ? 'font-semibold text-slate-900' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900']"
                                @click="library.openFolder(folder.id)"
                            >
                                {{ folder.name }}
                            </button>
                        </template>
                    </template>
                </div>

                <!-- Upload queue -->
                <div v-if="library.uploads.length > 0" class="rounded-lg border border-slate-200 bg-slate-50">
                    <div class="flex items-center justify-between px-3 py-2">
                        <p class="text-sm font-medium text-slate-700">{{ library.uploadsActive ? 'Uploading…' : 'Uploads' }}</p>
                        <button v-if="!library.uploadsActive" type="button" class="text-xs font-medium text-slate-500 hover:text-slate-700" @click="library.clearFinishedUploads()">
                            Dismiss
                        </button>
                    </div>
                    <ul class="max-h-48 divide-y divide-slate-200 overflow-y-auto border-t border-slate-200" aria-live="polite">
                        <li v-for="item in library.uploads" :key="item.id" class="px-3 py-2">
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="min-w-0 truncate text-slate-700">{{ item.name }}</span>
                                <span
                                    :class="[
                                        'shrink-0 text-xs font-medium',
                                        { queued: 'text-slate-400', uploading: 'text-indigo-600', done: 'text-emerald-600', failed: 'text-rose-600' }[item.status],
                                    ]"
                                >
                                    {{ { queued: 'Waiting', uploading: `${item.progress}%`, done: 'Uploaded', failed: 'Failed' }[item.status] }}
                                </span>
                            </div>
                            <div v-if="item.status === 'uploading'" class="mt-1.5 h-1 overflow-hidden rounded-full bg-slate-200">
                                <div class="h-full rounded-full bg-indigo-500 transition-[width]" :style="{ width: `${item.progress}%` }" />
                            </div>
                            <p v-if="item.message" class="mt-0.5 text-xs text-rose-600">{{ item.message }}</p>
                        </li>
                    </ul>
                </div>

                <!-- Subfolders -->
                <ul v-if="!library.searching && subfolders.length > 0" class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
                    <li
                        v-for="folder in subfolders"
                        :key="folder.id"
                        class="flex items-center gap-1 rounded-lg border border-slate-200 bg-white pr-1.5 transition hover:border-indigo-300"
                    >
                        <button type="button" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-lg p-2.5 text-left" @click="library.openFolder(folder.id)">
                            <AppIcon name="folder" class="text-amber-500" />
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium text-slate-900">{{ folder.name }}</span>
                                <span class="block text-xs text-slate-500">{{ folder.files_count }} {{ folder.files_count === 1 ? 'file' : 'files' }}</span>
                            </span>
                        </button>
                        <button
                            v-if="canUpdate"
                            type="button"
                            class="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                            :aria-label="`Rename or move the folder ${folder.name}`"
                            title="Rename or move"
                            @click="openFolderForm(folder)"
                        >
                            <AppIcon name="pencil" />
                        </button>
                        <button
                            v-if="canDelete"
                            type="button"
                            class="rounded p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                            :aria-label="`Delete the folder ${folder.name}`"
                            title="Delete folder"
                            @click="removeFolder(folder)"
                        >
                            <AppIcon name="trash" />
                        </button>
                    </li>
                </ul>

                <!-- Bulk actions -->
                <div v-if="selectedFiles.length > 0" class="flex flex-wrap items-center gap-2 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2">
                    <p class="mr-auto text-sm font-medium text-indigo-900">{{ selectedFiles.length }} selected</p>
                    <AppButton v-if="canUpdate" variant="secondary" size="sm" icon="folder" :disabled="bulkBusy" @click="openMove">Move</AppButton>
                    <AppButton v-if="canDelete" variant="danger" size="sm" icon="trash" :loading="bulkBusy" @click="deleteSelected">Delete</AppButton>
                    <AppButton variant="ghost" size="sm" @click="selectedIds = new Set()">Clear</AppButton>
                </div>

                <!-- Files -->
                <div v-if="library.loadError" class="rounded-lg border border-rose-200 bg-rose-50 p-6 text-center">
                    <p class="text-sm text-rose-700">{{ library.loadError }}</p>
                    <AppButton variant="secondary" size="sm" class="mt-3" @click="library.refresh()">Try again</AppButton>
                </div>

                <div v-else-if="isEmpty" class="rounded-lg border-2 border-dashed border-slate-200 px-6 py-14 text-center">
                    <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                        <AppIcon :name="library.searching ? 'search' : 'photo'" />
                    </span>
                    <template v-if="library.searching || library.filters.type !== (type ?? '')">
                        <p class="mt-3 text-sm font-medium text-slate-900">No files match</p>
                        <p class="mt-1 text-sm text-slate-500">Try a different name or file type.</p>
                    </template>
                    <template v-else>
                        <p class="mt-3 text-sm font-medium text-slate-900">{{ library.currentFolder ? 'This folder has no files yet' : 'No files here yet' }}</p>
                        <p v-if="canUpload" class="mt-1 text-sm text-slate-500">Drop files here, or use the Upload button.</p>
                    </template>
                </div>

                <template v-else>
                    <ul
                        v-if="view === 'grid'"
                        :class="['grid grid-cols-2 gap-3 transition-opacity sm:grid-cols-3 md:grid-cols-4 2xl:grid-cols-5', { 'opacity-50': library.loading }]"
                        :aria-busy="library.loading"
                    >
                        <template v-if="library.loading && library.files.length === 0">
                            <li v-for="index in 10" :key="index" class="aspect-[4/5] animate-pulse rounded-lg bg-slate-100" />
                        </template>
                        <li v-for="file in library.files" :key="file.id" class="relative">
                            <button
                                type="button"
                                :class="[
                                    'block w-full overflow-hidden rounded-lg border bg-white text-left transition hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                                    selectedIds.has(file.id) ? 'border-indigo-500 ring-2 ring-indigo-500/30' : 'border-slate-200 hover:border-indigo-300',
                                ]"
                                @click="activeFile = file"
                            >
                                <span class="block aspect-square bg-slate-100"><MediaThumbnail :file="file" /></span>
                                <span class="block p-2.5">
                                    <span class="block truncate text-sm font-medium text-slate-900" :title="file.name">{{ file.name }}</span>
                                    <span class="block truncate text-xs text-slate-500">
                                        <span class="uppercase">{{ file.extension }}</span> · {{ formatFileSize(file.size) }}
                                        <template v-if="library.searching && file.folder"> · {{ file.folder.name }}</template>
                                    </span>
                                </span>
                            </button>
                            <input
                                v-if="canBulkSelect"
                                type="checkbox"
                                class="absolute top-2 left-2 size-4 rounded border-slate-300 accent-indigo-600 shadow"
                                :checked="selectedIds.has(file.id)"
                                :aria-label="`Select ${file.name}`"
                                @change="toggleSelected(file)"
                            />
                            <button
                                type="button"
                                class="absolute top-1.5 right-1.5 rounded-md bg-white/90 p-1 text-slate-600 shadow hover:bg-white hover:text-indigo-600"
                                :aria-label="`Copy the URL of ${file.name}`"
                                title="Copy URL"
                                @click="copyUrl(file)"
                            >
                                <AppIcon name="copy" />
                            </button>
                        </li>
                    </ul>

                    <div v-else :class="['overflow-x-auto rounded-lg border border-slate-200 transition-opacity', { 'opacity-50': library.loading }]" :aria-busy="library.loading">
                        <table class="min-w-full divide-y divide-slate-200">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th v-if="canBulkSelect" class="w-10 py-3 pl-4">
                                        <input type="checkbox" class="size-4 rounded border-slate-300 accent-indigo-600" :checked="allSelected" aria-label="Select all files" @change="toggleAll" />
                                    </th>
                                    <th class="table-th">File</th>
                                    <th class="table-th">Type</th>
                                    <th class="table-th">Size</th>
                                    <th class="table-th">Folder</th>
                                    <th class="table-th">Uploaded</th>
                                    <th class="table-th text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                <tr v-for="file in library.files" :key="file.id" :class="selectedIds.has(file.id) ? 'bg-indigo-50/60' : 'hover:bg-slate-50'">
                                    <td v-if="canBulkSelect" class="py-3 pl-4">
                                        <input
                                            type="checkbox"
                                            class="size-4 rounded border-slate-300 accent-indigo-600"
                                            :checked="selectedIds.has(file.id)"
                                            :aria-label="`Select ${file.name}`"
                                            @change="toggleSelected(file)"
                                        />
                                    </td>
                                    <td class="table-td">
                                        <button type="button" class="flex max-w-xs items-center gap-3 text-left" @click="activeFile = file">
                                            <span class="block size-10 shrink-0 overflow-hidden rounded-md border border-slate-200 bg-slate-100">
                                                <MediaThumbnail :file="file" compact />
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block truncate font-medium text-slate-900 hover:text-indigo-600">{{ file.name }}</span>
                                                <span class="block truncate text-xs text-slate-500">{{ file.filename }}</span>
                                            </span>
                                        </button>
                                    </td>
                                    <td class="table-td whitespace-nowrap">{{ file.type_label }}</td>
                                    <td class="table-td whitespace-nowrap">{{ formatFileSize(file.size) }}</td>
                                    <td class="table-td whitespace-nowrap">{{ file.folder?.name ?? '—' }}</td>
                                    <td class="table-td whitespace-nowrap">{{ formatDate(file.created_at) }}</td>
                                    <td class="table-td">
                                        <div class="flex justify-end gap-1">
                                            <AppButton variant="ghost" size="sm" icon="copy" @click="copyUrl(file)">Copy URL</AppButton>
                                            <AppButton variant="ghost" size="sm" @click="activeFile = file">{{ selectable ? 'Select' : 'View' }}</AppButton>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>

                <DataPagination :meta="library.meta" class="rounded-lg border border-slate-200" @change="library.loadFiles" />
            </div>
        </div>

        <!-- Drop target -->
        <div
            v-if="dragDepth > 0"
            class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center border-4 border-dashed border-indigo-400 bg-indigo-50/90"
        >
            <p class="flex items-center gap-2 text-base font-semibold text-indigo-700">
                <AppIcon name="upload" />
                Drop files to upload to {{ library.currentFolder ? `“${library.currentFolder.name}”` : 'the Media Library' }}
            </p>
        </div>

        <input ref="fileInput" type="file" multiple class="sr-only" :accept="acceptedExtensions" tabindex="-1" aria-hidden="true" @change="onFilesChosen" />

        <AppModal v-model:open="folderModalOpen" :title="editingFolder ? 'Edit folder' : 'New folder'">
            <form id="media-folder-form" class="space-y-4" novalidate @submit.prevent="saveFolder">
                <FormInput v-model="folderForm.name" label="Name" :error="folderForm.errors.name" required />
                <FormSelect
                    v-model="folderForm.parentId"
                    label="Inside"
                    placeholder="Media Library (top level)"
                    :options="parentOptions"
                    :error="folderForm.errors.parent_id"
                />
                <p v-if="editingFolder" class="text-xs text-slate-500">Renaming or moving a folder never changes the URLs of the files inside it.</p>
            </form>
            <template #footer>
                <AppButton variant="secondary" @click="folderModalOpen = false">Cancel</AppButton>
                <AppButton type="submit" form="media-folder-form" :loading="folderForm.saving" :disabled="folderForm.name.trim() === ''">Save</AppButton>
            </template>
        </AppModal>

        <AppModal v-model:open="moveOpen" :title="`Move ${selectedFiles.length} ${selectedFiles.length === 1 ? 'file' : 'files'}`">
            <FormSelect v-model="moveTarget" label="Move to" placeholder="Media Library (no folder)" :options="folderOptions(library.folders)" />
            <p class="mt-2 text-xs text-slate-500">Moving files between folders does not change their URLs.</p>
            <template #footer>
                <AppButton variant="secondary" @click="moveOpen = false">Cancel</AppButton>
                <AppButton :loading="bulkBusy" @click="moveSelected">Move</AppButton>
            </template>
        </AppModal>

        <MediaFileDetails v-model:file="activeFile" :library="library" :selectable="selectable" @select="selectFile" />
    </div>
</template>
