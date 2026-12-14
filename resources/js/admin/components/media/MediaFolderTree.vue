<script setup lang="ts">
import { computed } from 'vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import type { MediaFolder } from '@admin/types';

/** One level of the folder tree; renders itself again for each folder's children. */
const props = withDefaults(
    defineProps<{
        folders: MediaFolder[];
        parentId?: number | null;
        currentId: number | null;
        depth?: number;
    }>(),
    { parentId: null, depth: 0 },
);

const emit = defineEmits<{ select: [id: number] }>();

const children = computed(() => props.folders.filter((folder) => folder.parent_id === props.parentId));
</script>

<template>
    <ul v-if="children.length > 0" class="space-y-0.5">
        <li v-for="folder in children" :key="folder.id">
            <button
                type="button"
                :aria-current="folder.id === currentId ? 'true' : undefined"
                :class="[
                    'flex w-full items-center gap-2 rounded-md py-1.5 pr-2 text-left text-sm transition',
                    folder.id === currentId ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-slate-700 hover:bg-slate-100',
                ]"
                :style="{ paddingLeft: `${0.5 + depth * 0.875}rem` }"
                @click="emit('select', folder.id)"
            >
                <AppIcon name="folder" :class="folder.id === currentId ? 'text-indigo-500' : 'text-amber-500'" />
                <span class="min-w-0 flex-1 truncate">{{ folder.name }}</span>
                <span class="text-xs text-slate-400">{{ folder.files_count }}</span>
            </button>
            <MediaFolderTree :folders="folders" :parent-id="folder.id" :current-id="currentId" :depth="depth + 1" @select="emit('select', $event)" />
        </li>
    </ul>
</template>
