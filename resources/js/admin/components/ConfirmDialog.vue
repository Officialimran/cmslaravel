<script setup lang="ts">
import { storeToRefs } from 'pinia';
import { computed } from 'vue';
import AppButton from './ui/AppButton.vue';
import AppModal from './ui/AppModal.vue';
import { useConfirmStore } from '@admin/stores/confirm';

const store = useConfirmStore();
const { options } = storeToRefs(store);

const open = computed({
    get: () => store.open,
    set: (value: boolean) => {
        if (!value) {
            store.settle(false);
        }
    },
});
</script>

<template>
    <AppModal v-model:open="open" :title="options.title" elevated>
        <p class="text-sm text-slate-600">{{ options.message }}</p>
        <template #footer>
            <AppButton variant="secondary" @click="store.settle(false)">Cancel</AppButton>
            <AppButton :variant="options.danger ? 'danger' : 'primary'" @click="store.settle(true)">
                {{ options.confirmLabel }}
            </AppButton>
        </template>
    </AppModal>
</template>
