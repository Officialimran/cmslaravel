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
import type { Brand, CatalogStatus } from '@admin/types';

const props = defineProps<{ brand: Brand | null }>();

const isEditing = computed(() => props.brand !== null);

const form = useForm({
    name: props.brand?.name ?? '',
    slug: props.brand?.slug ?? '',
    description: props.brand?.description ?? '',
    website_url: props.brand?.website_url ?? '',
    status: (props.brand?.status ?? 1) as CatalogStatus,
    meta_title: props.brand?.meta_title ?? '',
    meta_keyword: props.brand?.meta_keyword ?? '',
    meta_description: props.brand?.meta_description ?? '',
    logo: null as File | null,
    remove_logo: false,
});

function submit(): void {
    form.transform((data) => ({ ...data, ...(props.brand ? { _method: 'put' } : {}) })).post(props.brand ? `/admin/brands/${props.brand.id}` : '/admin/brands');
}
</script>

<template>
    <Head :title="isEditing ? 'Edit brand' : 'New brand'" />
    <PageHeader :title="isEditing ? 'Edit brand' : 'New brand'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/brands">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <div class="card space-y-4 p-5">
                <FormInput v-model="form.name" label="Brand name" :error="form.errors.name" required />
                <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the name." :error="form.errors.slug" />
                <FormInput v-model="form.website_url" type="url" label="Website URL" placeholder="www.example.com" hint="The full address, starting with https." :error="form.errors.website_url" />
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
            <div class="card p-5">
                <FormSelect
                    v-model="form.status"
                    label="Status"
                    :options="[
                        { value: 1, label: 'Active' },
                        { value: 0, label: 'Inactive' },
                    ]"
                    :error="form.errors.status"
                />
            </div>
            <div class="card p-5">
                <ImageUpload
                    v-model:file="form.logo"
                    v-model:removed="form.remove_logo"
                    label="Logo"
                    aspect="aspect-video"
                    fit="contain"
                    :max-size-mb="2"
                    :current-url="brand?.logo_url"
                    hint="JPG, PNG or WebP up to 2 MB."
                    :error="form.errors.logo"
                />
            </div>
            <div v-if="form.progress" class="h-1.5 overflow-hidden rounded-full bg-slate-200">
                <div class="h-full bg-indigo-500 transition-all" :style="{ width: `${form.progress.percentage ?? 0}%` }" />
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create brand' }}</AppButton>
        </div>
    </form>
</template>
