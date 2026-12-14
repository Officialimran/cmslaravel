import { router } from '@inertiajs/vue3';
import { reactive, watch, type UnwrapNestedRefs } from 'vue';

type FilterValues = Record<string, string>;

/**
 * Query-string filters for a server-paginated Inertia page.
 *
 * Changing a filter re-requests the current URL from page 1 (debounced so typing
 * in a search box is cheap), keeping component state and only reloading `only` props.
 */
export function useFilters<F extends FilterValues>(
    initial: F,
    current: Partial<Record<keyof F, unknown>> | unknown[] | null | undefined,
    options: { only: string[]; debounce?: number },
) {
    // Laravel serializes an empty `$request->only()` as [] rather than {}.
    const fromServer = (Array.isArray(current) ? {} : (current ?? {})) as Partial<Record<keyof F, unknown>>;
    const filters = reactive(
        Object.fromEntries(Object.entries(initial).map(([key, value]) => [key, String(fromServer[key as keyof F] ?? value)])),
    ) as UnwrapNestedRefs<F>;

    let timer: number | undefined;

    function query(page?: number): Record<string, string | number> {
        const params: Record<string, string | number> = Object.fromEntries(
            Object.entries(filters as FilterValues).filter(([, value]) => value !== ''),
        );

        if (page && page > 1) {
            params.page = page;
        }

        return params;
    }

    function visit(page?: number): void {
        router.get(window.location.pathname, query(page), {
            only: options.only,
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    watch(
        () => ({ ...(filters as FilterValues) }),
        () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => visit(), options.debounce ?? 300);
        },
    );

    return { filters, goTo: (page: number) => visit(page) };
}
