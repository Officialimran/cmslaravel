<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { fromDateTimeLocal, toDateTimeLocal } from '@admin/lib/format';
import type { Page, PageStatus } from '@admin/types';

const props = defineProps<{ page: Page | null }>();

const isEditing = computed(() => props.page !== null);

const form = useForm({
    title: props.page?.title ?? '',
    slug: props.page?.slug ?? '',
    excerpt: props.page?.excerpt ?? '',
    status: props.page?.status ?? ('inactive' as PageStatus),
    published_at: toDateTimeLocal(props.page?.published_at),
});

const statusOptions: { value: PageStatus; label: string }[] = [
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];

function submit(): void {
    form.transform((data) => ({ ...data, published_at: fromDateTimeLocal(data.published_at) }));

    if (props.page) {
        form.put(`/admin/pages/${props.page.id}`);
    } else {
        form.post('/admin/pages');
    }
}
</script>

<template>
    <Head :title="isEditing ? 'Edit page' : 'New page'" />
    <PageHeader :title="isEditing ? 'Edit page' : 'New page'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/pages">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="card min-w-0 space-y-4 p-5 lg:col-span-2">
            <FormInput v-model="form.title" label="Title" :error="form.errors.title" required />
            <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the title." :error="form.errors.slug" />
            <FormTextarea v-model="form.excerpt" label="Summary" :rows="3" :error="form.errors.excerpt" />
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <FormSelect v-model="form.status" label="Status" :options="statusOptions" :error="form.errors.status" />
                <FormInput
                    v-model="form.published_at"
                    label="Published date"
                    type="datetime-local"
                    hint="Defaults to now when the page is Active. A future date schedules it."
                    :error="form.errors.published_at"
                />
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create page' }}</AppButton>
        </div>
    </form>
</template>
