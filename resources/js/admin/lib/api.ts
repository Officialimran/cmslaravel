import { http } from '@inertiajs/vue3';

/**
 * A failed JSON request. `errors` holds Laravel's validation messages per field
 * (empty for non-validation failures); `status` is 0 when the server was not reached.
 */
export class ApiError extends Error {
    readonly status: number;
    readonly errors: Record<string, string[]>;

    constructor(message: string, status: number, errors: Record<string, string[]> = {}) {
        super(message);
        this.status = status;
        this.errors = errors;
    }

    /** The first validation message of a field, if it has one. */
    first(field: string): string | undefined {
        return this.errors[field]?.[0];
    }
}

interface RequestOptions {
    /** A plain object (sent as JSON) or FormData (sent as multipart). */
    data?: unknown;
    /** Query string values; empty ones are left out. */
    params?: Record<string, string | number | null | undefined>;
    /** Called with the upload progress as a percentage (0–100). */
    onUploadProgress?: (percentage: number) => void;
}

const STATUS_MESSAGES: Record<number, string> = {
    401: 'Your session has ended. Please sign in again.',
    403: 'You are not allowed to perform this action.',
    404: 'This item no longer exists.',
    413: 'The file is larger than the server allows.',
    419: 'Your session expired. Reload the page and try again.',
    429: 'Too many requests. Please wait a moment and try again.',
};

function toApiError(error: unknown): ApiError {
    const response = (error as { response?: { status: number; data: string } }).response;

    if (!response) {
        return new ApiError('The server could not be reached. Check your connection and try again.', 0);
    }

    let body: { message?: string; errors?: Record<string, string[]> } = {};

    try {
        body = JSON.parse(response.data);
    } catch {
        // Not JSON (e.g. an HTML error page from the web server): fall back to the status message.
    }

    const message = (response.status === 422 ? body.message : STATUS_MESSAGES[response.status]) ?? body.message ?? 'Something went wrong. Please try again.';

    return new ApiError(message, response.status, body.errors ?? {});
}

/**
 * JSON request to one of the panel's non-Inertia endpoints, sent through
 * Inertia's HTTP client so the session cookie and CSRF token are handled the
 * same way as for page visits. Rejects with an {@link ApiError}.
 */
export async function apiRequest<T = void>(method: 'get' | 'post' | 'put' | 'delete', url: string, options: RequestOptions = {}): Promise<T> {
    const params = Object.fromEntries(Object.entries(options.params ?? {}).filter(([, value]) => value !== '' && value !== null && value !== undefined));
    const { onUploadProgress } = options;

    try {
        const response = await http.getClient().request({
            method,
            url,
            params,
            data: options.data,
            headers: { Accept: 'application/json' },
            onUploadProgress: onUploadProgress ? (event) => onUploadProgress(event.percentage ?? 0) : undefined,
        });

        return (response.data ? JSON.parse(response.data) : undefined) as T;
    } catch (error) {
        throw toApiError(error);
    }
}
