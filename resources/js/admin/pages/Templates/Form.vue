<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import type { Template } from '@admin/types';

const props = defineProps<{ template: Template | null }>();

const isEditing = computed(() => props.template !== null);

const form = useForm({
    name: props.template?.name ?? '',
    slug: props.template?.slug ?? '',
    description: props.template?.description ?? '',
    status: props.template?.status ?? true,
});

function submit(): void {
    if (props.template) {
        form.put(`/admin/templates/${props.template.id}`);
    } else {
        form.post('/admin/templates');
    }
}
</script>

<template>
    <Head :title="isEditing ? 'Edit template' : 'New template'" />
    <PageHeader :title="isEditing ? 'Edit template' : 'New template'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/templates">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="card min-w-0 space-y-4 p-5 lg:col-span-2">
            <FormInput v-model="form.name" label="Name" :error="form.errors.name" required />
            <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the name." :error="form.errors.slug" />
            <FormTextarea v-model="form.description" label="Description" :rows="5" :error="form.errors.description" />
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-2 p-5">
                <FormCheckbox v-model="form.status" label="Active" description="Inactive templates are hidden from use." />
                <p v-if="form.errors.status" class="form-error">{{ form.errors.status }}</p>
            </div>

            <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create template' }}</AppButton>
        </div>
    </form>
</template>
