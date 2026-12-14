import { defineStore } from 'pinia';
import { ref } from 'vue';

export type ToastType = 'success' | 'error' | 'info';

export interface Toast {
    id: number;
    type: ToastType;
    message: string;
}

export const useToastStore = defineStore('toast', () => {
    const toasts = ref<Toast[]>([]);
    let nextId = 1;

    function push(type: ToastType, message: string, timeout = 4000): void {
        const id = nextId++;
        toasts.value.push({ id, type, message });
        window.setTimeout(() => dismiss(id), timeout);
    }

    function dismiss(id: number): void {
        toasts.value = toasts.value.filter((toast) => toast.id !== id);
    }

    return {
        toasts,
        dismiss,
        success: (message: string) => push('success', message),
        error: (message: string) => push('error', message, 6000),
        info: (message: string) => push('info', message),
    };
});
