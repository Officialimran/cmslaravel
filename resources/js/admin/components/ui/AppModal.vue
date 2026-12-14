<script lang="ts">
/** Open modals, oldest first, so Escape only closes the one on top. */
const openModals: symbol[] = [];
</script>

<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue';
import AppIcon from './AppIcon.vue';

withDefaults(
    defineProps<{
        title: string;
        size?: 'md' | 'lg' | 'xl';
        /** Stack above other modals regardless of mount order (confirmation dialogs). */
        elevated?: boolean;
    }>(),
    { size: 'md', elevated: false },
);

const open = defineModel<boolean>('open', { required: true });
const token = Symbol('modal');

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && openModals.at(-1) === token) {
        open.value = false;
    }
}

function release(): void {
    const index = openModals.indexOf(token);

    if (index !== -1) {
        openModals.splice(index, 1);
    }

    document.removeEventListener('keydown', onKeydown);
}

watch(open, (isOpen) => {
    if (isOpen) {
        openModals.push(token);
        document.addEventListener('keydown', onKeydown);
    } else {
        release();
    }
});

onBeforeUnmount(release);
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="duration-150 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="duration-100 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                :class="['fixed inset-0 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 sm:items-center', elevated ? 'z-45' : 'z-40']"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    :aria-label="title"
                    :class="['card w-full', { md: 'max-w-lg', lg: 'max-w-3xl', xl: 'max-w-6xl' }[size]]"
                >
                    <div class="flex items-center justify-between gap-4 border-b border-slate-200 px-5 py-4">
                        <h2 class="min-w-0 truncate text-base font-semibold text-slate-900">{{ title }}</h2>
                        <button type="button" class="rounded p-1 text-slate-400 hover:text-slate-600" aria-label="Close" @click="open = false">
                            <AppIcon name="x" />
                        </button>
                    </div>
                    <div class="px-5 py-4">
                        <slot />
                    </div>
                    <div v-if="$slots.footer" class="flex flex-wrap justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3">
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
