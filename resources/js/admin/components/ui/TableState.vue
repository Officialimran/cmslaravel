<script setup lang="ts">
/** Full-width table row shown when a list is empty. */
defineProps<{ colspan: number; empty: boolean; emptyText?: string }>();
</script>

<template>
    <tr v-if="empty">
        <td :colspan="colspan" class="px-4 py-10 text-center text-sm text-slate-500">{{ emptyText ?? 'No records found.' }}</td>
    </tr>
</template>
