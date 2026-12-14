<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Category, Option, Paginated } from '@admin/types';

const props = defineProps<{
    categories: Paginated<Category>;
    filters: Record<string, string> | unknown[];
    parentOptions: Option[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '' }, props.filters, { only: ['categories', 'filters'] });

const modalOpen = ref(false);
const editing = ref<Category | null>(null);
const form = useForm({ name: '', slug: '', description: '', parent_id: null as number | null, is_active: true });

const parents = computed(() => props.parentOptions.filter((c) => c.id !== editing.value?.id).map((c) => ({ value: c.id, label: c.name })));

function openForm(category: Category | null = null): void {
    editing.value = category;
    form.reset();
    form.clearErrors();

    if (category) {
        form.name = category.name;
        form.slug = category.slug;
        form.description = category.description ?? '';
        form.parent_id = category.parent_id;
        form.is_active = category.is_active;
    }

    modalOpen.value = true;
}

function submit(): void {
    const options = { preserveScroll: true, onSuccess: () => (modalOpen.value = false) };

    if (editing.value) {
        form.put(`/admin/categories/${editing.value.id}`, options);
    } else {
        form.post('/admin/categories', options);
    }
}

async function remove(category: Category): Promise<void> {
    const message = category.posts_count
        ? `"${category.name}" has ${category.posts_count} post(s); they will be removed from this category.`
        : `Delete "${category.name}"?`;

    if (await confirm.ask({ title: 'Delete category', message, confirmLabel: 'Delete' })) {
        router.delete(`/admin/categories/${category.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Categories" />
    <PageHeader title="Categories" description="Organise posts into a hierarchy of topics.">
        <template #actions>
            <AppButton v-if="can('categories.create')" icon="plus" @click="openForm()">New category</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="border-b border-slate-200 p-4">
            <input v-model="filters.search" type="search" placeholder="Search categories…" class="form-control sm:max-w-xs" aria-label="Search categories" />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Name</th>
                        <th class="table-th">Parent</th>
                        <th class="table-th">Posts</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="5" :empty="categories.data.length === 0" />
                    <tr v-for="category in categories.data" :key="category.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <p class="font-medium text-slate-900">{{ category.name }}</p>
                            <p class="text-xs text-slate-500">/{{ category.slug }}</p>
                        </td>
                        <td class="table-td">{{ category.parent?.name ?? '—' }}</td>
                        <td class="table-td">{{ category.posts_count ?? 0 }}</td>
                        <td class="table-td">
                            <AppBadge :color="category.is_active ? 'green' : 'gray'">{{ category.is_active ? 'Active' : 'Hidden' }}</AppBadge>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('categories.update')" variant="ghost" size="sm" icon="pencil" @click="openForm(category)">Edit</AppButton>
                                <AppButton
                                    v-if="can('categories.delete')"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-rose-600 hover:text-rose-700"
                                    @click="remove(category)"
                                >
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="categories.meta" @change="goTo" />
    </div>

    <AppModal v-model:open="modalOpen" :title="editing ? 'Edit category' : 'New category'">
        <form id="category-form" class="space-y-4" novalidate @submit.prevent="submit">
            <FormInput v-model="form.name" label="Name" :error="form.errors.name" required />
            <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the name." :error="form.errors.slug" />
            <FormSelect v-model="form.parent_id" label="Parent" placeholder="None (top level)" :options="parents" :error="form.errors.parent_id" />
            <FormTextarea v-model="form.description" label="Description" :rows="3" :error="form.errors.description" />
            <FormCheckbox v-model="form.is_active" label="Active" description="Hidden categories are not shown on the website." />
        </form>
        <template #footer>
            <AppButton variant="secondary" @click="modalOpen = false">Cancel</AppButton>
            <AppButton type="submit" form="category-form" :loading="form.processing">Save</AppButton>
        </template>
    </AppModal>
</template>
