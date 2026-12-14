<script setup lang="ts">
import FormInput from '@admin/components/ui/FormInput.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';

/** Meta title / keyword / description, shared by product, category and brand forms. */
defineProps<{ errors: Partial<Record<'meta_title' | 'meta_keyword' | 'meta_description', string>>; titlePlaceholder?: string }>();

const metaTitle = defineModel<string>('metaTitle', { default: '' });
const metaKeyword = defineModel<string>('metaKeyword', { default: '' });
const metaDescription = defineModel<string>('metaDescription', { default: '' });
</script>

<template>
    <div class="card space-y-4 p-5">
        <div>
            <h2 class="text-sm font-semibold text-slate-900">Search engine optimization</h2>
            <p class="mt-1 text-xs text-slate-500">How this page appears in search results and link previews.</p>
        </div>
        <FormInput
            v-model="metaTitle"
            label="Meta title"
            :placeholder="titlePlaceholder"
            :hint="`${metaTitle.length}/60 characters recommended`"
            :error="errors.meta_title"
        />
        <FormInput v-model="metaKeyword" label="Meta keywords" hint="Comma separated." :error="errors.meta_keyword" />
        <div>
            <FormTextarea v-model="metaDescription" label="Meta description" :rows="3" :error="errors.meta_description" />
            <p class="mt-1 text-xs text-slate-500">{{ metaDescription.length }}/160 characters recommended</p>
        </div>
    </div>
</template>
