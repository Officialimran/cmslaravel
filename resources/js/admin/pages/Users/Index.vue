<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import UserFormModal from '@admin/components/users/UserFormModal.vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDate, formatDateTime, titleCase } from '@admin/lib/format';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Paginated, User, UserStatus } from '@admin/types';

const props = defineProps<{
    users: Paginated<User>;
    filters: Record<string, string> | unknown[];
    roles: string[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', role: '', status: '' }, props.filters, { only: ['users', 'filters'] });

const modalOpen = ref(false);
const editing = ref<User | null>(null);
const statusColor: Record<UserStatus, 'green' | 'amber' | 'red'> = { active: 'green', inactive: 'amber', banned: 'red' };

function openForm(user: User | null = null): void {
    editing.value = user;
    modalOpen.value = true;
}

async function remove(user: User): Promise<void> {
    if (await confirm.ask({ title: 'Delete user', message: `Delete ${user.name}? This signs them out of the website.`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/users/${user.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Users" />
    <PageHeader title="Users" description="Website customers and subscribers. These accounts cannot access the admin panel.">
        <template #actions>
            <AppButton v-if="can('users.create')" icon="plus" @click="openForm()">New user</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-3">
            <input v-model="filters.search" type="search" placeholder="Search name or email…" class="form-control" aria-label="Search users" />
            <FormSelect v-model="filters.role" :options="[{ value: '', label: 'Any role' }, ...roles.map((r) => ({ value: r, label: r }))]" aria-label="Filter by role" />
            <FormSelect
                v-model="filters.status"
                :options="[
                    { value: '', label: 'Any status' },
                    { value: 'active', label: 'Active' },
                    { value: 'inactive', label: 'Inactive' },
                    { value: 'banned', label: 'Banned' },
                ]"
                aria-label="Filter by status"
            />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Name</th>
                        <th class="table-th">Roles</th>
                        <th class="table-th">Status</th>
                        <th class="table-th">Last login</th>
                        <th class="table-th">Joined</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="users.data.length === 0" />
                    <tr v-for="user in users.data" :key="user.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <p class="font-medium text-slate-900">{{ user.name }}</p>
                            <p class="text-xs text-slate-500">{{ user.email }}</p>
                        </td>
                        <td class="table-td">
                            <div class="flex flex-wrap gap-1">
                                <AppBadge v-for="role in user.roles" :key="role" color="sky">{{ role }}</AppBadge>
                            </div>
                        </td>
                        <td class="table-td"><AppBadge :color="statusColor[user.status]">{{ titleCase(user.status) }}</AppBadge></td>
                        <td class="table-td text-slate-500">{{ formatDateTime(user.last_login_at) }}</td>
                        <td class="table-td text-slate-500">{{ formatDate(user.created_at) }}</td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('users.update')" variant="ghost" size="sm" icon="pencil" @click="openForm(user)">Edit</AppButton>
                                <AppButton v-if="can('users.delete')" variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(user)">
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="users.meta" @change="goTo" />
    </div>

    <UserFormModal v-model:open="modalOpen" :user="editing" :roles="roles" />
</template>
