import type { MediaFolder, MediaTypeKey, MediaUploadRule } from '@admin/types';

/** Label and colours of each file type (the tile shown instead of a thumbnail). */
export const MEDIA_TYPES: Record<MediaTypeKey, { plural: string; tile: string; badge: string }> = {
    image: { plural: 'Images', tile: 'bg-sky-50', badge: 'bg-sky-600' },
    video: { plural: 'Videos', tile: 'bg-violet-50', badge: 'bg-violet-600' },
    pdf: { plural: 'PDFs', tile: 'bg-rose-50', badge: 'bg-rose-600' },
    document: { plural: 'Word documents', tile: 'bg-blue-50', badge: 'bg-blue-600' },
    spreadsheet: { plural: 'Spreadsheets', tile: 'bg-emerald-50', badge: 'bg-emerald-600' },
    presentation: { plural: 'Presentations', tile: 'bg-amber-50', badge: 'bg-amber-600' },
};

export function formatFileSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB'];
    let value = bytes / 1024;
    let unit = 0;

    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${value >= 100 ? Math.round(value) : value.toFixed(1).replace(/\.0$/, '')} ${units[unit]}`;
}

/** The folders from the library root down to (and including) the given folder. */
export function folderTrail(folders: MediaFolder[], id: number | null): MediaFolder[] {
    const byId = new Map(folders.map((folder) => [folder.id, folder]));
    const trail: MediaFolder[] = [];
    let current = id === null ? undefined : byId.get(id);

    // The length guard stops a malformed parent chain from looping forever.
    while (current && trail.length <= folders.length) {
        trail.unshift(current);
        current = current.parent_id === null ? undefined : byId.get(current.parent_id);
    }

    return trail;
}

/** Ids of every folder nested inside the given folder, at any depth. */
export function descendantFolderIds(folders: MediaFolder[], id: number): Set<number> {
    const descendants = new Set<number>();
    const queue = [id];

    while (queue.length > 0) {
        const parentId = queue.shift();

        for (const folder of folders) {
            if (folder.parent_id === parentId && !descendants.has(folder.id)) {
                descendants.add(folder.id);
                queue.push(folder.id);
            }
        }
    }

    return descendants;
}

/** Folders as select options in tree order, indented by depth. `exclude` hides folders (and with them their subfolders). */
export function folderOptions(folders: MediaFolder[], exclude: Set<number> = new Set()): { value: number; label: string }[] {
    const options: { value: number; label: string }[] = [];

    function walk(parentId: number | null, depth: number): void {
        for (const folder of folders) {
            if (folder.parent_id === parentId && !exclude.has(folder.id)) {
                options.push({ value: folder.id, label: `${'— '.repeat(depth)}${folder.name}` });
                walk(folder.id, depth + 1);
            }
        }
    }

    walk(null, 0);

    return options;
}

/**
 * Client-side pre-check of a file against the upload rules, for instant feedback.
 * The server validates again (including the file's real content) and is the source of truth.
 */
export function checkUpload(file: File, rules: MediaUploadRule[]): string | null {
    const extension = file.name.includes('.') ? (file.name.split('.').pop() ?? '').toLowerCase() : '';
    const rule = rules.find((candidate) => candidate.extensions.includes(extension));

    if (!rule) {
        return extension ? `.${extension} files are not allowed here.` : 'Files without an extension are not allowed.';
    }

    if (file.size > rule.max_bytes) {
        return `${rule.label} files may not be larger than ${formatFileSize(rule.max_bytes)}.`;
    }

    return null;
}

/** Copy text to the clipboard. Falls back to a hidden textarea where the Clipboard API is unavailable (plain http). */
export async function copyText(text: string): Promise<boolean> {
    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);

            return true;
        } catch {
            // Permission denied: try the fallback below.
        }
    }

    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();

    try {
        return document.execCommand('copy');
    } catch {
        return false;
    } finally {
        textarea.remove();
    }
}

/** Parse delimited text into rows of cells (quoted cells may contain the delimiter, quotes and line breaks). */
export function parseCsv(text: string, maxRows: number): string[][] {
    const firstLine = text.slice(0, text.indexOf('\n') === -1 ? undefined : text.indexOf('\n'));
    const delimiter = firstLine.split(';').length > firstLine.split(',').length ? ';' : ',';
    const rows: string[][] = [];
    let row: string[] = [];
    let cell = '';
    let quoted = false;

    for (let index = 0; index < text.length && rows.length < maxRows; index++) {
        const char = text[index];

        if (quoted) {
            if (char === '"' && text[index + 1] === '"') {
                cell += '"';
                index++;
            } else if (char === '"') {
                quoted = false;
            } else {
                cell += char;
            }
        } else if (char === '"') {
            quoted = true;
        } else if (char === delimiter) {
            row.push(cell);
            cell = '';
        } else if (char === '\n') {
            row.push(cell.replace(/\r$/, ''));
            rows.push(row);
            row = [];
            cell = '';
        } else {
            cell += char;
        }
    }

    if (rows.length < maxRows && (cell !== '' || row.length > 0)) {
        row.push(cell);
        rows.push(row);
    }

    return rows;
}
