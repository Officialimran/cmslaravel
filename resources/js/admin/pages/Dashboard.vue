<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import type { IconName } from '@admin/components/ui/icons';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDate } from '@admin/lib/format';
import type { DashboardSummary, PostStatus } from '@admin/types';

const props = defineProps<{ summary: DashboardSummary }>();

const { admin } = usePermissions();

interface StatCard {
    label: string;
    value: number;
    detail: string;
    icon: IconName;
}

/** Only sections the admin may view are present in `summary` (filtered server-side). */
const cards = computed<StatCard[]>(() => {
    const stats = props.summary.stats;
    const result: StatCard[] = [];

    if (stats.posts) {
        result.push({ label: 'Posts', value: stats.posts.total, detail: `${stats.posts.by_status.active ?? 0} active`, icon: 'document' });
    }
    if (stats.users) {
        result.push({ label: 'Users', value: stats.users.total, detail: `${stats.users.new_this_week} new this week`, icon: 'users' });
    }
    if (stats.admins) {
        result.push({ label: 'Admins', value: stats.admins.total, detail: `${stats.admins.active} active`, icon: 'shield' });
    }
    if (stats.categories) {
        result.push({ label: 'Categories', value: stats.categories.total, detail: 'Content taxonomy', icon: 'folder' });
    }
    if (stats.roles) {
        result.push({ label: 'Roles', value: stats.roles.admin + stats.roles.user, detail: `${stats.roles.admin} admin · ${stats.roles.user} user`, icon: 'key' });
    }

    return result;
});

const statusColor: Record<PostStatus, 'green' | 'gray'> = { active: 'green', inactive: 'gray' };
</script>

<template>
    <Head title="Dashboard" />
    <PageHeader :title="`Welcome back, ${admin?.name ?? ''}`" description="Here is what is happening across your site." />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div v-for="card in cards" :key="card.label" class="card p-5">
            <div class="flex items-center justify-between text-slate-500">
                <span class="text-sm font-medium">{{ card.label }}</span>
                <AppIcon :name="card.icon" />
            </div>
            <p class="mt-3 text-3xl font-semibold text-slate-900">{{ card.value }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ card.detail }}</p>
        </div>
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <section v-if="summary.recent.posts" class="card">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h2 class="font-semibold text-slate-900">Recent posts</h2>
                <Link href="/admin/posts" class="text-sm text-indigo-600 hover:text-indigo-500">View all</Link>
            </div>
            <ul class="divide-y divide-slate-100">
                <li v-for="post in summary.recent.posts" :key="post.id" class="flex items-center justify-between gap-4 px-5 py-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-slate-800">{{ post.title }}</p>
                        <p class="text-xs text-slate-500">{{ post.author?.name ?? 'Unknown' }} · {{ formatDate(post.created_at) }}</p>
                    </div>
                    <AppBadge :color="statusColor[post.status]">{{ post.status }}</AppBadge>
                </li>
                <li v-if="summary.recent.posts.length === 0" class="px-5 py-6 text-center text-sm text-slate-500">No posts yet.</li>
            </ul>
        </section>

        <section v-if="summary.recent.users" class="card">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h2 class="font-semibold text-slate-900">Newest users</h2>
                <Link href="/admin/users" class="text-sm text-indigo-600 hover:text-indigo-500">View all</Link>
            </div>
            <ul class="divide-y divide-slate-100">
                <li v-for="user in summary.recent.users" :key="user.id" class="flex items-center justify-between gap-4 px-5 py-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-slate-800">{{ user.name }}</p>
                        <p class="truncate text-xs text-slate-500">{{ user.email }}</p>
                    </div>
                    <div class="flex gap-1">
                        <AppBadge v-for="role in user.roles" :key="role" color="indigo">{{ role }}</AppBadge>
                    </div>
                </li>
                <li v-if="summary.recent.users.length === 0" class="px-5 py-6 text-center text-sm text-slate-500">No users yet.</li>
            </ul>
        </section>
    </div>
</template>
