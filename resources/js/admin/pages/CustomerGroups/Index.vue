<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { CatalogStatus, CustomerGroup } from '@admin/types';

defineProps<{ groups: { data: CustomerGroup[] } }>();

const { can } = usePermissions();
const confirm = useConfirmStore();

const open = ref(false);
const editing = ref<CustomerGroup | null>(null);
const form = useForm({ name: '', slug: '', description: '', is_default: false, status: 1 as CatalogStatus });

function openForm(group: CustomerGroup | null): void {
    editing.value = group;
    form.clearErrors();
    form.defaults({
        name: group?.name ?? '',
        slug: group?.slug ?? '',
        description: group?.description ?? '',
        is_default: group?.is_default ?? false,
        status: group?.status ?? 1,
    });
    form.reset();
    open.value = true;
}

function save(): void {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };

    if (editing.value) {
        form.put(`/admin/customer-groups/${editing.value.id}`, options);
    } else {
        form.post('/admin/customer-groups', options);
    }
}

async function remove(group: CustomerGroup): Promise<void> {
    const note = group.customers_count ? ` Its ${group.customers_count} customers will have no group.` : '';

    if (await confirm.ask({ title: 'Delete customer group', message: `Delete "${group.name}"?${note}`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/customer-groups/${group.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Customer groups" />
    <PageHeader title="Customer groups" description="Segments of customers. New customers join the default group.">
        <template #actions>
            <AppButton v-if="can('customer-groups.create')" icon="plus" @click="openForm(null)">New group</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Group</th>
                        <th class="table-th">Description</th>
                        <th class="table-th text-right">Customers</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="5" :empty="groups.data.length === 0" empty-text="No customer groups yet." />
                    <tr v-for="group in groups.data" :key="group.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <p class="flex items-center gap-2 font-medium text-slate-900">
                                {{ group.name }}
                                <AppBadge v-if="group.is_default" color="indigo">Default</AppBadge>
                            </p>
                            <p class="text-xs text-slate-500">{{ group.slug }}</p>
                        </td>
                        <td class="table-td max-w-md text-slate-600">{{ group.description ?? '—' }}</td>
                        <td class="table-td text-right tabular-nums">
                            <Link :href="`/admin/customers?customer_group_id=${group.id}`" class="text-indigo-600 hover:underline">{{ group.customers_count ?? 0 }}</Link>
                        </td>
                        <td class="table-td">
                            <AppBadge :color="group.status ? 'green' : 'gray'">{{ group.status ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('customer-groups.update')" variant="ghost" size="sm" icon="pencil" @click="openForm(group)">Edit</AppButton>
                                <AppButton
                                    v-if="can('customer-groups.delete') && !group.is_default"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-rose-600 hover:text-rose-700"
                                    @click="remove(group)"
                                >
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <AppModal v-model:open="open" :title="editing ? 'Edit customer group' : 'New customer group'">
        <form class="space-y-4" novalidate @submit.prevent="save">
            <FormInput v-model="form.name" label="Name" :error="form.errors.name" required />
            <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the name." :error="form.errors.slug" />
            <FormTextarea v-model="form.description" label="Description" :rows="3" :error="form.errors.description" />
            <FormSelect
                v-model="form.status"
                label="Status"
                :disabled="editing?.is_default"
                :options="[
                    { value: 1, label: 'Active' },
                    { value: 0, label: 'Inactive' },
                ]"
                :error="form.errors.status"
            />
            <FormCheckbox
                v-model="form.is_default"
                label="Default group"
                :description="editing?.is_default ? 'To change it, make another group the default.' : 'New customers join this group.'"
                :disabled="editing?.is_default"
            />
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="open = false">Cancel</AppButton>
                <AppButton type="submit" :loading="form.processing">Save</AppButton>
            </div>
        </form>
    </AppModal>
</template>
