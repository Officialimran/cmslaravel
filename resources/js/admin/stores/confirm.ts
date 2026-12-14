import { defineStore } from 'pinia';
import { ref } from 'vue';

export interface ConfirmOptions {
    title: string;
    message: string;
    confirmLabel?: string;
    danger?: boolean;
}

/**
 * Promise-based confirmation dialog: `if (await confirm.ask({...})) { ... }`.
 */
export const useConfirmStore = defineStore('confirm', () => {
    const open = ref(false);
    const options = ref<ConfirmOptions>({ title: '', message: '' });
    let resolver: ((value: boolean) => void) | null = null;

    function ask(opts: ConfirmOptions): Promise<boolean> {
        resolver?.(false);
        options.value = { confirmLabel: 'Confirm', danger: true, ...opts };
        open.value = true;

        return new Promise((resolve) => {
            resolver = resolve;
        });
    }

    function settle(value: boolean): void {
        open.value = false;
        resolver?.(value);
        resolver = null;
    }

    return { open, options, ask, settle };
});
