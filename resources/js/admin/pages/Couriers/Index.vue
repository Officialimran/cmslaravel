<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Courier } from '@admin/types';

defineProps<{ couriers: Courier[] }>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const open = ref(false);
const editing = ref<Courier | null>(null);
const form = useForm({ name: '', code: '', phone: '', website: '', tracking_url: '', is_active: true });

function openForm(courier: Courier | null): void {
    editing.value = courier;
    form.clearErrors();
    form.defaults({
        name: courier?.name ?? '',
        code: courier?.code ?? '',
        phone: courier?.phone ?? '',
        website: courier?.website ?? '',
        tracking_url: courier?.tracking_url ?? '',
        is_active: courier?.is_active ?? true,
    });
    form.reset();
    open.value = true;
}

function save(): void {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };

    if (editing.value) {
        form.put(`/admin/couriers/${editing.value.id}`, options);
    } else {
        form.post('/admin/couriers', options);
    }
}

async function remove(courier: Courier): Promise<void> {
    if (await confirm.ask({ title: 'Delete courier', message: `Delete ${courier.name}? Existing shipments keep its name.`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/couriers/${courier.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Couriers" />
    <PageHeader title="Couriers" description="Delivery companies you hand parcels to. A tracking address turns tracking numbers into links.">
        <template #actions>
            <AppButton v-if="can('shipping.update')" icon="plus" @click="openForm(null)">Add courier</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Courier</th>
                        <th class="table-th">Contact</th>
                        <th class="table-th">Tracking</th>
                        <th class="table-th text-right">Shipments</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="couriers.length === 0" empty-text="No couriers yet." />
                    <tr v-for="courier in couriers" :key="courier.id" class="hover:bg-slate-50">
                        <td class="table-td">
                            <p class="font-medium text-slate-900">{{ courier.name }}</p>
                            <p class="text-xs text-slate-500">{{ courier.code }}</p>
                        </td>
                        <td class="table-td text-sm text-slate-600">
                            <p>{{ courier.phone ?? '—' }}</p>
                            <a v-if="courier.website" :href="courier.website" target="_blank" rel="noopener" class="text-xs text-indigo-600 hover:underline">{{ courier.website }}</a>
                        </td>
                        <td class="table-td max-w-xs truncate font-mono text-xs text-slate-500">{{ courier.tracking_url ?? 'No tracking page' }}</td>
                        <td class="table-td text-right tabular-nums">{{ courier.shipments_count ?? 0 }}</td>
                        <td class="table-td"><AppBadge :color="courier.is_active ? 'green' : 'gray'">{{ courier.is_active ? 'Active' : 'Inactive' }}</AppBadge></td>
                        <td class="table-td">
                            <div v-if="can('shipping.update')" class="flex justify-end gap-1">
                                <AppButton variant="ghost" size="sm" icon="pencil" @click="openForm(courier)">Edit</AppButton>
                                <AppButton variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(courier)">Delete</AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <AppModal v-model:open="open" :title="editing ? 'Edit courier' : 'Add courier'">
        <form class="space-y-4" novalidate @submit.prevent="save">
            <FormInput v-model="form.name" label="Name" :error="form.errors.name" required />
            <FormInput v-model="form.code" label="Code" hint="Leave blank to generate from the name." :error="form.errors.code" />
            <FormInput v-model="form.phone" label="Phone" :error="form.errors.phone" />
            <FormInput v-model="form.website" type="url" label="Website" :error="form.errors.website" />
            <FormInput v-model="form.tracking_url" type="url" label="Tracking page address" hint="Put {tracking} where the tracking number goes." :error="form.errors.tracking_url" />
            <FormCheckbox v-model="form.is_active" label="Active" description="Inactive couriers are hidden when creating shipments." />
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="open = false">Cancel</AppButton>
                <AppButton type="submit" :loading="form.processing">Save</AppButton>
            </div>
        </form>
    </AppModal>
</template>
