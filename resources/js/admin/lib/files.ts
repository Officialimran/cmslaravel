export const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'] as const;

/** Browsers report .ico files under either MIME type. */
export const FAVICON_TYPES = ['image/png', 'image/x-icon', 'image/vnd.microsoft.icon', 'image/webp'] as const;

/**
 * Client-side pre-check so the admin gets instant feedback. The server
 * validates again (type, size and dimensions) and is the source of truth.
 */
export function validateImageFile(file: File, maxSizeMb: number, allowedTypes: readonly string[] = IMAGE_TYPES): string | null {
    if (!allowedTypes.includes(file.type)) {
        return `Unsupported file type. Allowed: ${[...new Set(allowedTypes.map((t) => (t.includes('icon') ? 'ICO' : t.replace('image/', '').toUpperCase())))].join(', ')}.`;
    }

    if (file.size > maxSizeMb * 1024 * 1024) {
        return `The image must be ${maxSizeMb} MB or smaller.`;
    }

    return null;
}
