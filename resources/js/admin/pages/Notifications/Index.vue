<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { useFilters } from '@admin/composables/useFilters';
import { formatDateTime } from '@admin/lib/format';
import type { AppNotification, Paginated } from '@admin/types';

const props = defineProps<{
    notifications: Paginated<AppNotification>;
    filters: { filter: string | null };
}>();

const { filters, goTo } = useFilters({ filter: '' }, { filter: props.filters.filter ?? '' }, { only: ['notifications', 'filters'] });

function markAllRead(): void {
    router.post('/admin/notifications/read', {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Notifications" />
    <PageHeader title="Notifications" description="New orders, returns, reviews, customers and stock alerts for the areas you manage.">
        <template #actions>
            <AppButton variant="secondary" icon="check" @click="markAllRead">Mark all as read</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="border-b border-slate-200 p-4 sm:w-64">
            <FormSelect
                v-model="filters.filter"
                :options="[
                    { value: '', label: 'All notifications' },
                    { value: 'unread', label: 'Unread only' },
                ]"
                aria-label="Show"
            />
        </div>
        <ul class="divide-y divide-slate-100">
            <li v-if="notifications.data.length === 0" class="px-5 py-10 text-center text-sm text-slate-500">You are all caught up.</li>
            <li v-for="notification in notifications.data" :key="notification.id">
                <Link :href="`/admin/notifications/${notification.id}`" class="flex gap-3 px-5 py-4 hover:bg-slate-50">
                    <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="notification.read ? 'bg-transparent' : 'bg-indigo-500'" :aria-label="notification.read ? undefined : 'Unread'" />
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm" :class="notification.read ? 'text-slate-700' : 'font-semibold text-slate-900'">{{ notification.title }}</span>
                        <span class="block text-sm text-slate-600">{{ notification.message }}</span>
                        <span class="mt-0.5 block text-xs text-slate-400">{{ formatDateTime(notification.created_at) }}</span>
                    </span>
                </Link>
            </li>
        </ul>
        <DataPagination :meta="notifications.meta" @change="goTo" />
    </div>
</template>
