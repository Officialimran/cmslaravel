<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDate } from '@admin/lib/format';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Option, Paginated, Service } from '@admin/types';

const props = defineProps<{
    services: Paginated<Service>;
    filters: Record<string, string> | unknown[];
    categories: Option[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters(
    {
        search: '',
        status: '',
        category_id: '',
        is_featured: '',
        is_trending: '',
        is_home: '',
        published_from: '',
        published_to: '',
        sort: '',
    },
    props.filters,
    { only: ['services', 'filters'] },
);

const placements = ['is_featured', 'is_trending', 'is_home'] as const;
type Placement = (typeof placements)[number];

/** One select drives the three placement flags (featured / trending / homepage). */
const placement = computed<Placement | ''>({
    get: () => placements.find((flag) => filters[flag] === '1') ?? '',
    set: (selected) => {
        for (const flag of placements) {
            filters[flag] = flag === selected ? '1' : '';
        }
    },
});

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

function resetFilters(): void {
    for (const key of Object.keys(filters) as (keyof typeof filters)[]) {
        filters[key] = '';
    }
}

async function remove(service: Service): Promise<void> {
    if (await confirm.ask({ title: 'Delete service', message: `Delete "${service.title}"?`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/services/${service.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Services" />
    <PageHeader title="Services" description="Services offered on the website.">
        <template #actions>
            <AppButton v-if="can('services.create')" icon="plus" href="/admin/services/create">New service</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <input v-model="filters.search" type="search" placeholder="Search titles…" class="form-control" aria-label="Search services" />
            <FormSelect
                v-model="filters.status"
                :options="[
                    { value: '', label: 'Any status' },
                    { value: '1', label: 'Active' },
                    { value: '0', label: 'Inactive' },
                ]"
                aria-label="Filter by status"
            />
            <FormSelect
                v-model="filters.category_id"
                :options="[{ value: '', label: 'Any category' }, ...categories.map((c) => ({ value: String(c.id), label: c.name }))]"
                aria-label="Filter by category"
            />
            <FormSelect
                v-model="placement"
                :options="[
                    { value: '', label: 'Any placement' },
                    { value: 'is_featured', label: 'Featured' },
                    { value: 'is_trending', label: 'Trending' },
                    { value: 'is_home', label: 'On homepage' },
                ]"
                aria-label="Filter by placement"
            />
            <FormInput v-model="filters.published_from" type="date" aria-label="Published from" title="Published from" />
            <FormInput v-model="filters.published_to" type="date" aria-label="Published to" title="Published to" />
            <FormSelect
                v-model="filters.sort"
                :options="[
                    { value: '', label: 'Newest first' },
                    { value: 'id', label: 'Oldest first' },
                    { value: '-published_at', label: 'Published: latest' },
                    { value: 'published_at', label: 'Published: earliest' },
                    { value: 'title', label: 'Title: A → Z' },
                    { value: '-title', label: 'Title: Z → A' },
                ]"
                aria-label="Sort services"
            />
            <AppButton variant="secondary" :disabled="!hasFilters" @click="resetFilters">Clear filters</AppButton>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Title</th>
                        <th class="table-th">Categories</th>
                        <th class="table-th">Placement</th>
                        <th class="table-th">Status</th>
                        <th class="table-th">Published</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="services.data.length === 0" />
                    <tr v-for="service in services.data" :key="service.id" class="hover:bg-slate-50">
                        <td class="table-td max-w-sm">
                            <div class="flex items-center gap-3">
                                <img v-if="service.thumbnail_url" :src="service.thumbnail_url" alt="" class="size-10 shrink-0 rounded-md object-cover" loading="lazy" />
                                <div v-else class="size-10 shrink-0 rounded-md bg-slate-100" aria-hidden="true" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900">{{ service.title }}</p>
                                    <p class="truncate text-xs text-slate-500">/{{ service.slug }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="table-td">
                            <div v-if="service.categories?.length" class="flex max-w-56 flex-wrap gap-1">
                                <AppBadge v-for="category in service.categories" :key="category.id">{{ category.name }}</AppBadge>
                            </div>
                            <span v-else>—</span>
                        </td>
                        <td class="table-td">
                            <div v-if="service.is_featured || service.is_trending || service.is_home" class="flex flex-wrap gap-1">
                                <AppBadge v-if="service.is_featured" color="indigo">Featured</AppBadge>
                                <AppBadge v-if="service.is_trending" color="amber">Trending</AppBadge>
                                <AppBadge v-if="service.is_home" color="sky">Home</AppBadge>
                            </div>
                            <span v-else>—</span>
                        </td>
                        <td class="table-td">
                            <AppBadge :color="service.status ? 'green' : 'gray'">{{ service.status ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td whitespace-nowrap text-slate-500">{{ formatDate(service.published_at) }}</td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('services.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/services/${service.id}/edit`">Edit</AppButton>
                                <AppButton v-if="can('services.delete')" variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(service)">
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="services.meta" @change="goTo" />
    </div>
</template>
