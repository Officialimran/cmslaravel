<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDate, titleCase } from '@admin/lib/format';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Option, Paginated, Post, PostStatus } from '@admin/types';

const props = defineProps<{
    posts: Paginated<Post>;
    filters: Record<string, string> | unknown[];
    categories: Option[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', status: '', category_id: '' }, props.filters, { only: ['posts', 'filters'] });

const statusColor: Record<PostStatus, 'green' | 'gray'> = { active: 'green', inactive: 'gray' };

async function remove(post: Post): Promise<void> {
    if (await confirm.ask({ title: 'Delete post', message: `Delete "${post.title}"?`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/posts/${post.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Posts" />
    <PageHeader title="Posts" description="Articles and pages published on the website.">
        <template #actions>
            <AppButton v-if="can('posts.create')" icon="plus" href="/admin/posts/create">New post</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-3">
            <input v-model="filters.search" type="search" placeholder="Search titles…" class="form-control" aria-label="Search posts" />
            <FormSelect
                v-model="filters.status"
                :options="[
                    { value: '', label: 'Any status' },
                    { value: 'active', label: 'Active' },
                    { value: 'inactive', label: 'Inactive' },
                ]"
                aria-label="Filter by status"
            />
            <FormSelect
                v-model="filters.category_id"
                :options="[{ value: '', label: 'Any category' }, ...categories.map((c) => ({ value: String(c.id), label: c.name }))]"
                aria-label="Filter by category"
            />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Title</th>
                        <th class="table-th">Categories</th>
                        <th class="table-th">Author</th>
                        <th class="table-th">Status</th>
                        <th class="table-th">Published</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="posts.data.length === 0" />
                    <tr v-for="post in posts.data" :key="post.id" class="hover:bg-slate-50">
                        <td class="table-td max-w-sm">
                            <div class="flex items-center gap-3">
                                <img v-if="post.thumbnail_url" :src="post.thumbnail_url" alt="" class="size-10 shrink-0 rounded-md object-cover" loading="lazy" />
                                <div v-else class="size-10 shrink-0 rounded-md bg-slate-100" aria-hidden="true" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900">{{ post.title }}</p>
                                    <p class="truncate text-xs text-slate-500">/{{ post.slug }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="table-td">{{ post.categories?.map((category) => category.name).join(', ') || '—' }}</td>
                        <td class="table-td">{{ post.author?.name ?? '—' }}</td>
                        <td class="table-td"><AppBadge :color="statusColor[post.status]">{{ titleCase(post.status) }}</AppBadge></td>
                        <td class="table-td text-slate-500">{{ formatDate(post.published_at) }}</td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('posts.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/posts/${post.id}/edit`">Edit</AppButton>
                                <AppButton v-if="can('posts.delete')" variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(post)">
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="posts.meta" @change="goTo" />
    </div>
</template>
