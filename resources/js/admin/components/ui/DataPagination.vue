<script setup lang="ts">
import AppIcon from './AppIcon.vue';
import type { PaginationMeta } from '@admin/types';

defineProps<{ meta: PaginationMeta | null }>();
const emit = defineEmits<{ change: [page: number] }>();
</script>

<template>
    <div v-if="meta && meta.total > 0" class="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-sm text-slate-600">
        <p>
            Showing <span class="font-medium">{{ meta.from }}</span>–<span class="font-medium">{{ meta.to }}</span>
            of <span class="font-medium">{{ meta.total }}</span>
        </p>
        <div class="flex items-center gap-1">
            <button
                type="button"
                class="rounded-md p-1.5 hover:bg-slate-100 disabled:opacity-40"
                :disabled="meta.current_page <= 1"
                aria-label="Previous page"
                @click="emit('change', meta.current_page - 1)"
            >
                <AppIcon name="chevronLeft" />
            </button>
            <span class="px-2">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
            <button
                type="button"
                class="rounded-md p-1.5 hover:bg-slate-100 disabled:opacity-40"
                :disabled="meta.current_page >= meta.last_page"
                aria-label="Next page"
                @click="emit('change', meta.current_page + 1)"
            >
                <AppIcon name="chevronRight" />
            </button>
        </div>
    </div>
</template>
