<script setup lang="ts">
import { computed } from 'vue';
import { MEDIA_TYPES } from '@admin/lib/media';
import type { MediaFile } from '@admin/types';

/** Fills its container with the image itself, or a coloured tile naming the file's extension. */
const props = defineProps<{ file: MediaFile; compact?: boolean }>();

const style = computed(() => MEDIA_TYPES[props.file.type]);
</script>

<template>
    <img v-if="file.type === 'image'" :src="file.url" :alt="file.name" loading="lazy" decoding="async" class="size-full object-cover" />
    <div v-else :class="['flex size-full items-center justify-center', style.tile]">
        <span
            :class="[
                'rounded font-bold tracking-wide text-white uppercase',
                style.badge,
                compact ? 'px-1 py-0.5 text-[0.6rem]' : 'px-2.5 py-1 text-xs shadow-sm',
            ]"
        >
            {{ file.extension }}
        </span>
    </div>
</template>
