<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import ImageUpload from '@admin/components/ui/ImageUpload.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import type { BlogCategory, BlogStatus } from '@admin/types';

const props = defineProps<{ category: BlogCategory | null }>();

const isEditing = computed(() => props.category !== null);

const form = useForm({
    name: props.category?.name ?? '',
    slug: props.category?.slug ?? '',
    description: props.category?.description ?? '',
    status: props.category?.status ?? ('active' as BlogStatus),
    image: null as File | null,
    remove_image: false,
});

const statusOptions: { value: BlogStatus; label: string }[] = [
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];

function submit(): void {
    // The image is sent as multipart; PHP only parses multipart on POST, so updates spoof PUT.
    form.transform((data) => ({ ...data, ...(props.category ? { _method: 'put' } : {}) })).post(
        props.category ? `/admin/blog-categories/${props.category.id}` : '/admin/blog-categories',
    );
}
</script>

<template>
    <Head :title="isEditing ? 'Edit blog category' : 'New blog category'" />
    <PageHeader :title="isEditing ? 'Edit blog category' : 'New blog category'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/blog-categories">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="card min-w-0 space-y-4 p-5 lg:col-span-2">
            <FormInput v-model="form.name" label="Name" :error="form.errors.name" required />
            <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the name." :error="form.errors.slug" />
            <FormTextarea v-model="form.description" label="Description" :rows="5" :error="form.errors.description" />
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <FormSelect v-model="form.status" label="Status" :options="statusOptions" :error="form.errors.status" />
            </div>

            <div class="card p-5">
                <ImageUpload
                    v-model:file="form.image"
                    v-model:removed="form.remove_image"
                    label="Image"
                    aspect="aspect-video"
                    :max-size-mb="2"
                    :current-url="category?.image_url"
                    hint="Shown with the category on the website. Up to 2 MB."
                    :error="form.errors.image"
                />
            </div>

            <div v-if="form.progress" class="h-1.5 overflow-hidden rounded-full bg-slate-200">
                <div class="h-full bg-indigo-500 transition-all" :style="{ width: `${form.progress.percentage ?? 0}%` }" />
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create category' }}</AppButton>
        </div>
    </form>
</template>
