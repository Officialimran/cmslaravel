<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Guard, Role } from '@admin/types';

defineProps<{ guard: Guard; roles: Role[] }>();

const { can } = usePermissions();
const confirm = useConfirmStore();

const isSuperAdminRole = (role: Role) => role.name === 'Super Admin' && role.guard_name === 'admin';

async function remove(role: Role): Promise<void> {
    const message = role.accounts_count
        ? `"${role.name}" is assigned to ${role.accounts_count} account(s). They will lose its permissions.`
        : `Delete the "${role.name}" role?`;

    if (await confirm.ask({ title: 'Delete role', message, confirmLabel: 'Delete' })) {
        router.delete(`/admin/roles/${role.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Roles" />
    <PageHeader title="Roles" description="Roles bundle permissions. Admin and user roles are separate and never overlap.">
        <template #actions>
            <AppButton v-if="can('roles.create')" icon="plus" :href="`/admin/roles/create?guard=${guard}`">New role</AppButton>
        </template>
    </PageHeader>

    <div class="mb-4 inline-flex rounded-lg border border-slate-200 bg-white p-1" role="tablist">
        <Link
            v-for="option in (['admin', 'user'] as const)"
            :key="option"
            :href="`/admin/roles?guard=${option}`"
            role="tab"
            preserve-scroll
            :aria-selected="guard === option"
            :class="['rounded-md px-4 py-1.5 text-sm font-medium', guard === option ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100']"
        >
            {{ option === 'admin' ? 'Admin roles' : 'User roles' }}
        </Link>
    </div>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="role in roles" :key="role.id" class="card flex flex-col p-5">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h2 class="font-semibold text-slate-900">{{ role.name }}</h2>
                    <p class="text-xs text-slate-500">{{ role.accounts_count ?? 0 }} account(s)</p>
                </div>
                <AppBadge v-if="role.is_system" color="indigo">System</AppBadge>
            </div>

            <p class="mt-4 flex-1 text-sm text-slate-600">
                <template v-if="isSuperAdminRole(role)">Full access to everything (bypasses permission checks).</template>
                <template v-else>{{ role.permissions?.length ?? 0 }} permission(s)</template>
            </p>

            <div class="mt-4 flex gap-2 border-t border-slate-100 pt-4">
                <AppButton v-if="can('roles.update') && !isSuperAdminRole(role)" variant="secondary" size="sm" icon="pencil" :href="`/admin/roles/${role.id}/edit`">
                    Edit
                </AppButton>
                <AppButton
                    v-if="can('roles.delete') && !role.is_system"
                    variant="ghost"
                    size="sm"
                    icon="trash"
                    class="text-rose-600 hover:text-rose-700"
                    @click="remove(role)"
                >
                    Delete
                </AppButton>
            </div>
        </div>
    </div>
</template>
