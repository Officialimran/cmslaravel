<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { ShippingClass } from '@admin/types';

defineProps<{ classes: ShippingClass[] }>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const open = ref(false);
const editing = ref<ShippingClass | null>(null);
const form = useForm({ name: '', slug: '', description: '' });

function openForm(shippingClass: ShippingClass | null): void {
    editing.value = shippingClass;
    form.clearErrors();
    form.defaults({ name: shippingClass?.name ?? '', slug: shippingClass?.slug ?? '', description: shippingClass?.description ?? '' });
    form.reset();
    open.value = true;
}

function save(): void {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };

    if (editing.value) {
        form.put(`/admin/shipping-classes/${editing.value.id}`, options);
    } else {
        form.post('/admin/shipping-classes', options);
    }
}

async function remove(shippingClass: ShippingClass): Promise<void> {
    const note = shippingClass.products_count ? ` Its ${shippingClass.products_count} products will have no shipping class.` : '';

    if (await confirm.ask({ title: 'Delete shipping class', message: `Delete "${shippingClass.name}"?${note}`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/shipping-classes/${shippingClass.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Shipping classes" />
    <PageHeader title="Shipping classes" description="Group products that cost more to ship. Flat-rate delivery options can add a per-item charge for each class.">
        <template #actions>
            <AppButton v-if="can('shipping.update')" icon="plus" @click="openForm(null)">New class</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50">
                <tr>
                    <th class="table-th">Class</th>
                    <th class="table-th">Description</th>
                    <th class="table-th text-right">Products</th>
                    <th class="table-th text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <TableState :colspan="4" :empty="classes.length === 0" empty-text="No shipping classes yet." />
                <tr v-for="shippingClass in classes" :key="shippingClass.id" class="hover:bg-slate-50">
                    <td class="table-td">
                        <p class="font-medium text-slate-900">{{ shippingClass.name }}</p>
                        <p class="text-xs text-slate-500">{{ shippingClass.slug }}</p>
                    </td>
                    <td class="table-td max-w-md text-slate-600">{{ shippingClass.description ?? '—' }}</td>
                    <td class="table-td text-right tabular-nums">{{ shippingClass.products_count ?? 0 }}</td>
                    <td class="table-td">
                        <div v-if="can('shipping.update')" class="flex justify-end gap-1">
                            <AppButton variant="ghost" size="sm" icon="pencil" @click="openForm(shippingClass)">Edit</AppButton>
                            <AppButton variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(shippingClass)">Delete</AppButton>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <AppModal v-model:open="open" :title="editing ? 'Edit shipping class' : 'New shipping class'">
        <form class="space-y-4" novalidate @submit.prevent="save">
            <FormInput v-model="form.name" label="Name" :error="form.errors.name" required />
            <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the name." :error="form.errors.slug" />
            <FormTextarea v-model="form.description" label="Description" :rows="2" :error="form.errors.description" />
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="open = false">Cancel</AppButton>
                <AppButton type="submit" :loading="form.processing">Save</AppButton>
            </div>
        </form>
    </AppModal>
</template>
