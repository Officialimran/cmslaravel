<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AdminFormModal from '@admin/components/admins/AdminFormModal.vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDateTime } from '@admin/lib/format';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Admin, Paginated } from '@admin/types';

const props = defineProps<{
    admins: Paginated<Admin>;
    filters: Record<string, string> | unknown[];
    roles: string[];
    assignableRoles: string[];
}>();

const { can, admin: currentAdmin } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', role: '', status: '' }, props.filters, { only: ['admins', 'filters'] });

const modalOpen = ref(false);
const editing = ref<Admin | null>(null);

function openForm(admin: Admin | null = null): void {
    editing.value = admin;
    modalOpen.value = true;
}

async function remove(admin: Admin): Promise<void> {
    if (await confirm.ask({ title: 'Delete admin', message: `Delete ${admin.name}? They will be signed out immediately.`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/admins/${admin.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Admins" />
    <PageHeader title="Admins" description="Accounts that can sign in to this admin panel.">
        <template #actions>
            <AppButton v-if="can('admins.create')" icon="plus" @click="openForm()">New admin</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-3">
            <input v-model="filters.search" type="search" placeholder="Search name or email…" class="form-control" aria-label="Search admins" />
            <FormSelect v-model="filters.role" :options="[{ value: '', label: 'Any role' }, ...roles.map((r) => ({ value: r, label: r }))]" aria-label="Filter by role" />
            <FormSelect
                v-model="filters.status"
                :options="[
                    { value: '', label: 'Any status' },
                    { value: 'active', label: 'Active' },
                    { value: 'inactive', label: 'Inactive' },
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
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="5" :empty="admins.data.length === 0" />
                    <tr v-for="admin in admins.data" :key="admin.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <p class="font-medium text-slate-900">{{ admin.name }}</p>
                            <p class="text-xs text-slate-500">{{ admin.email }}</p>
                        </td>
                        <td class="table-td">
                            <div class="flex flex-wrap gap-1">
                                <AppBadge v-for="role in admin.roles" :key="role" :color="role === 'Super Admin' ? 'indigo' : 'sky'">{{ role }}</AppBadge>
                                <span v-if="!admin.roles?.length" class="text-xs text-slate-400">No role</span>
                            </div>
                        </td>
                        <td class="table-td">
                            <AppBadge :color="admin.is_active ? 'green' : 'amber'">{{ admin.is_active ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td text-slate-500">{{ formatDateTime(admin.last_login_at) }}</td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('admins.update')" variant="ghost" size="sm" icon="pencil" @click="openForm(admin)">Edit</AppButton>
                                <AppButton
                                    v-if="can('admins.delete') && admin.id !== currentAdmin?.id"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-rose-600 hover:text-rose-700"
                                    @click="remove(admin)"
                                >
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DataPagination :meta="admins.meta" @change="goTo" />
    </div>

    <AdminFormModal v-model:open="modalOpen" :admin="editing" :assignable-roles="assignableRoles" />
</template>
