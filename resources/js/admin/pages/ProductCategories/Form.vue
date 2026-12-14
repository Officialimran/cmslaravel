<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import SeoFieldsCard from '@admin/components/ecommerce/SeoFieldsCard.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import ImageUpload from '@admin/components/ui/ImageUpload.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import type { CatalogStatus, CategoryTreeOption, ProductCategory } from '@admin/types';

const props = defineProps<{ category: ProductCategory | null; parents: CategoryTreeOption[] }>();

const isEditing = computed(() => props.category !== null);

const form = useForm({
    parent_id: (props.category?.parent_id ?? '') as number | '',
    name: props.category?.name ?? '',
    slug: props.category?.slug ?? '',
    description: props.category?.description ?? '',
    position: props.category?.position ?? 0,
    status: (props.category?.status ?? 1) as CatalogStatus,
    meta_title: props.category?.meta_title ?? '',
    meta_keyword: props.category?.meta_keyword ?? '',
    meta_description: props.category?.meta_description ?? '',
    image: null as File | null,
    remove_image: false,
    icon: null as File | null,
    remove_icon: false,
});

const parentOptions = computed(() => [
    { value: '' as number | '', label: 'None (top level)' },
    ...props.parents.map((parent) => ({ value: parent.id as number | '', label: `${'— '.repeat(parent.depth)}${parent.name}` })),
]);

function submit(): void {
    form.transform((data) => ({ ...data, ...(props.category ? { _method: 'put' } : {}) })).post(
        props.category ? `/admin/product-categories/${props.category.id}` : '/admin/product-categories',
    );
}
</script>

<template>
    <Head :title="isEditing ? 'Edit product category' : 'New product category'" />
    <PageHeader :title="isEditing ? 'Edit product category' : 'New product category'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/product-categories">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <div class="card space-y-4 p-5">
                <FormInput v-model="form.name" label="Name" :error="form.errors.name" required />
                <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the name." :error="form.errors.slug" />
                <FormSelect v-model="form.parent_id" label="Parent category" :options="parentOptions" :error="form.errors.parent_id" />
                <FormTextarea v-model="form.description" label="Description" :rows="5" :error="form.errors.description" />
            </div>

            <SeoFieldsCard
                v-model:meta-title="form.meta_title"
                v-model:meta-keyword="form.meta_keyword"
                v-model:meta-description="form.meta_description"
                :title-placeholder="form.name"
                :errors="form.errors"
            />
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <FormSelect
                    v-model="form.status"
                    label="Status"
                    :options="[
                        { value: 1, label: 'Active' },
                        { value: 0, label: 'Inactive' },
                    ]"
                    :error="form.errors.status"
                />
                <FormInput v-model="form.position" type="number" label="Position" hint="Lower numbers are listed first." :error="form.errors.position" />
            </div>

            <div class="card space-y-5 p-5">
                <ImageUpload
                    v-model:file="form.image"
                    v-model:removed="form.remove_image"
                    label="Category image"
                    aspect="aspect-video"
                    :max-size-mb="2"
                    :current-url="category?.image_url"
                    hint="Banner shown on the category page. Up to 2 MB."
                    :error="form.errors.image"
                />
                <ImageUpload
                    v-model:file="form.icon"
                    v-model:removed="form.remove_icon"
                    label="Category icon"
                    aspect="aspect-square"
                    fit="contain"
                    :max-size-mb="0.5"
                    :types="['image/png', 'image/webp', 'image/jpeg']"
                    :current-url="category?.icon_url"
                    hint="Small icon for menus. PNG, WebP or JPG up to 512 KB."
                    :error="form.errors.icon"
                />
            </div>

            <div v-if="form.progress" class="h-1.5 overflow-hidden rounded-full bg-slate-200">
                <div class="h-full bg-indigo-500 transition-all" :style="{ width: `${form.progress.percentage ?? 0}%` }" />
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create category' }}</AppButton>
        </div>
    </form>
</template>
