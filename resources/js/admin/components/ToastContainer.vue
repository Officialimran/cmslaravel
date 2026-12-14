<script setup lang="ts">
import { storeToRefs } from 'pinia';
import AppIcon from './ui/AppIcon.vue';
import { useToastStore } from '@admin/stores/toast';

const store = useToastStore();
const { toasts } = storeToRefs(store);

const styles = {
    success: { icon: 'check', classes: 'border-emerald-200 text-emerald-800' },
    error: { icon: 'alert', classes: 'border-rose-200 text-rose-800' },
    info: { icon: 'info', classes: 'border-sky-200 text-sky-800' },
} as const;
</script>

<template>
    <div class="pointer-events-none fixed inset-x-0 top-4 z-50 flex flex-col items-center gap-2 px-4 sm:items-end" aria-live="polite">
        <TransitionGroup
            enter-active-class="duration-200 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-for="toast in toasts"
                :key="toast.id"
                :class="['pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg border bg-white px-4 py-3 text-sm shadow-lg', styles[toast.type].classes]"
                role="status"
            >
                <AppIcon :name="styles[toast.type].icon" />
                <p class="flex-1">{{ toast.message }}</p>
                <button type="button" class="text-slate-400 hover:text-slate-600" aria-label="Dismiss" @click="store.dismiss(toast.id)">
                    <AppIcon name="x" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
