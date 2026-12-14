import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { ApiError, apiRequest } from '@admin/lib/api';
import { checkUpload, descendantFolderIds } from '@admin/lib/media';
import { useToastStore } from '@admin/stores/toast';
import type { MediaFile, MediaFolder, MediaSort, MediaTypeKey, MediaUploadRule, Paginated, PaginationMeta } from '@admin/types';

const BASE_URL = '/admin/media';

/** One file in the upload queue. */
export interface MediaUpload {
    id: number;
    name: string;
    size: number;
    /** Percentage sent so far (0–100). */
    progress: number;
    status: 'queued' | 'uploading' | 'done' | 'failed';
    message: string | null;
}

interface FolderIndexResponse {
    data: MediaFolder[];
    meta: { root_files_count: number; total_files_count: number; upload_rules: MediaUploadRule[] };
}

interface UploadJob {
    item: MediaUpload;
    file: File;
    folderId: number | null;
}

/** The message to show for a failed request. */
export function errorMessage(error: unknown): string {
    return error instanceof ApiError ? error.message : 'Something went wrong. Please try again.';
}

/**
 * State and actions of the Media Library, backed by the panel's JSON endpoints
 * (App\Http\Controllers\Api\V1\Admin\Media{File,Folder}Controller).
 *
 * The browser is "drive-like": it shows the files of the current folder
 * (`folderId`, null = library root). A search looks in every folder.
 * Actions reject with an ApiError so forms can show field messages.
 */
export function useMediaLibrary(options: { lockedType?: MediaTypeKey } = {}) {
    const toast = useToastStore();

    const folders = ref<MediaFolder[]>([]);
    const rootFilesCount = ref(0);
    const totalFilesCount = ref(0);
    const allUploadRules = ref<MediaUploadRule[]>([]);

    const files = ref<MediaFile[]>([]);
    const meta = ref<PaginationMeta | null>(null);
    const loading = ref(true);
    const loadError = ref<string | null>(null);

    const folderId = ref<number | null>(null);
    const filters = reactive({
        search: '',
        type: (options.lockedType ?? '') as MediaTypeKey | '',
        sort: 'newest' as MediaSort,
    });

    const uploads = ref<MediaUpload[]>([]);

    const searching = computed(() => filters.search.trim() !== '');
    const currentFolder = computed(() => folders.value.find((folder) => folder.id === folderId.value) ?? null);
    const uploadsActive = computed(() => uploads.value.some((upload) => upload.status === 'queued' || upload.status === 'uploading'));
    /** Upload rules that apply here: only the locked type's when the browser is limited to one type. */
    const uploadRules = computed(() => allUploadRules.value.filter((rule) => !options.lockedType || rule.type === options.lockedType));

    let latestRequest = 0;
    let searchTimer: number | undefined;

    async function loadFolders(): Promise<void> {
        try {
            const response = await apiRequest<FolderIndexResponse>('get', `${BASE_URL}/folders`);

            folders.value = response.data;
            rootFilesCount.value = response.meta.root_files_count;
            totalFilesCount.value = response.meta.total_files_count;
            allUploadRules.value = response.meta.upload_rules;

            // The open folder may have been deleted (here or by someone else).
            if (folderId.value !== null && !response.data.some((folder) => folder.id === folderId.value)) {
                folderId.value = null;
            }
        } catch (error) {
            toast.error(errorMessage(error));
        }
    }

    async function loadFiles(page = meta.value?.current_page ?? 1): Promise<void> {
        const request = ++latestRequest;
        loading.value = true;

        try {
            const response = await apiRequest<Paginated<MediaFile>>('get', `${BASE_URL}/files`, {
                params: {
                    search: filters.search.trim(),
                    type: filters.type,
                    sort: filters.sort,
                    folder: searching.value ? '' : (folderId.value ?? 'root'),
                    page,
                },
            });

            // A newer request was started while this one was in flight: its result wins.
            if (request !== latestRequest) {
                return;
            }

            // The last page emptied (files deleted or moved): step back to the new last page.
            if (response.data.length === 0 && response.meta.current_page > 1) {
                await loadFiles(response.meta.last_page);

                return;
            }

            files.value = response.data;
            meta.value = response.meta;
            loadError.value = null;
        } catch (error) {
            if (request === latestRequest) {
                loadError.value = errorMessage(error);
            }
        } finally {
            if (request === latestRequest) {
                loading.value = false;
            }
        }
    }

    async function refresh(): Promise<void> {
        await Promise.all([loadFolders(), loadFiles()]);
    }

    function openFolder(id: number | null): void {
        filters.search = '';
        folderId.value = id;
    }

    watch([folderId, () => filters.type, () => filters.sort], () => void loadFiles(1));

    watch(
        () => filters.search,
        () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => void loadFiles(1), 300);
        },
    );

    onBeforeUnmount(() => window.clearTimeout(searchTimer));

    /*
     * Uploads: files are checked client-side, then sent one at a time into the
     * folder that was open when they were added.
     */

    const queue: UploadJob[] = [];
    let nextUploadId = 1;
    let draining = false;

    function upload(selected: File[]): void {
        for (const file of selected) {
            const problem = checkUpload(file, uploadRules.value);
            const item = reactive<MediaUpload>({
                id: nextUploadId++,
                name: file.name,
                size: file.size,
                progress: 0,
                status: problem ? 'failed' : 'queued',
                message: problem,
            });

            uploads.value.push(item);

            if (!problem) {
                queue.push({ item, file, folderId: folderId.value });
            }
        }

        void drainQueue();
    }

    async function drainQueue(): Promise<void> {
        if (draining) {
            return;
        }

        draining = true;
        let uploaded = 0;

        for (let job = queue.shift(); job; job = queue.shift()) {
            const { item } = job;
            const body = new FormData();
            body.append('file', job.file);

            if (job.folderId !== null) {
                body.append('folder_id', String(job.folderId));
            }

            item.status = 'uploading';

            try {
                await apiRequest('post', `${BASE_URL}/files`, { data: body, onUploadProgress: (percentage) => (item.progress = percentage) });
                item.status = 'done';
                item.progress = 100;
                uploaded++;
            } catch (error) {
                item.status = 'failed';
                item.message = error instanceof ApiError ? (error.first('file') ?? error.first('folder_id') ?? error.message) : errorMessage(error);
            }
        }

        draining = false;

        if (uploaded > 0) {
            toast.success(uploaded === 1 ? 'File uploaded.' : `${uploaded} files uploaded.`);
            await refresh();
        }
    }

    function clearFinishedUploads(): void {
        uploads.value = uploads.value.filter((item) => item.status === 'queued' || item.status === 'uploading');
    }

    /*
     * Files
     */

    /** Rename (`name`), move (`folder_id`) or change the URL (`path`) of a file. */
    async function updateFile(file: MediaFile, changes: { name?: string; folder_id?: number | null; path?: string }): Promise<MediaFile> {
        const { data: updated } = await apiRequest<{ data: MediaFile }>('put', `${BASE_URL}/files/${file.id}`, { data: changes });

        if (updated.folder_id !== file.folder_id) {
            await refresh();
        } else {
            files.value = files.value.map((candidate) => (candidate.id === updated.id ? updated : candidate));
        }

        return updated;
    }

    async function deleteFile(file: MediaFile): Promise<void> {
        await apiRequest('delete', `${BASE_URL}/files/${file.id}`);
        await refresh();
    }

    /** Run an action on several files, then reload. Resolves to the number of files that failed. */
    async function forEachFile(targets: MediaFile[], action: (file: MediaFile) => Promise<unknown>): Promise<number> {
        let failed = 0;

        for (const file of targets) {
            try {
                await action(file);
            } catch {
                failed++;
            }
        }

        await refresh();

        return failed;
    }

    function moveFiles(targets: MediaFile[], targetFolderId: number | null): Promise<number> {
        return forEachFile(targets, (file) => apiRequest('put', `${BASE_URL}/files/${file.id}`, { data: { folder_id: targetFolderId } }));
    }

    function deleteFiles(targets: MediaFile[]): Promise<number> {
        return forEachFile(targets, (file) => apiRequest('delete', `${BASE_URL}/files/${file.id}`));
    }

    /*
     * Folders
     */

    async function createFolder(name: string, parentId: number | null): Promise<void> {
        await apiRequest('post', `${BASE_URL}/folders`, { data: { name, parent_id: parentId } });
        await loadFolders();
    }

    async function updateFolder(folder: MediaFolder, name: string, parentId: number | null): Promise<void> {
        await apiRequest('put', `${BASE_URL}/folders/${folder.id}`, { data: { name, parent_id: parentId } });
        await loadFolders();
    }

    /** Delete a folder and its subfolders; the files inside move to the parent folder. */
    async function deleteFolder(folder: MediaFolder): Promise<void> {
        const removed = descendantFolderIds(folders.value, folder.id).add(folder.id);

        await apiRequest('delete', `${BASE_URL}/folders/${folder.id}`);

        if (folderId.value !== null && removed.has(folderId.value)) {
            // Changing the folder reloads the files through the watcher.
            folderId.value = folder.parent_id;
            await loadFolders();
        } else {
            await refresh();
        }
    }

    void refresh();

    return reactive({
        folders,
        rootFilesCount,
        totalFilesCount,
        uploadRules,
        files,
        meta,
        loading,
        loadError,
        folderId,
        currentFolder,
        filters,
        searching,
        uploads,
        uploadsActive,
        lockedType: options.lockedType ?? null,
        loadFiles,
        refresh,
        openFolder,
        upload,
        clearFinishedUploads,
        updateFile,
        deleteFile,
        moveFiles,
        deleteFiles,
        createFolder,
        updateFolder,
        deleteFolder,
    });
}

export type MediaLibrary = ReturnType<typeof useMediaLibrary>;
