<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import type { CatalogStatus, Warehouse } from '@admin/types';

const props = defineProps<{ warehouse: Warehouse | null }>();

const isEditing = computed(() => props.warehouse !== null);
const isDefault = computed(() => props.warehouse?.is_default ?? false);

const form = useForm({
    name: props.warehouse?.name ?? '',
    code: props.warehouse?.code ?? '',
    contact_person: props.warehouse?.contact_person ?? '',
    phone: props.warehouse?.phone ?? '',
    email: props.warehouse?.email ?? '',
    address: props.warehouse?.address ?? '',
    city: props.warehouse?.city ?? '',
    country: props.warehouse?.country ?? 'BD',
    is_default: props.warehouse?.is_default ?? false,
    status: (props.warehouse?.status ?? 1) as CatalogStatus,
});

function submit(): void {
    if (props.warehouse) {
        form.put(`/admin/warehouses/${props.warehouse.id}`);
    } else {
        form.post('/admin/warehouses');
    }
}
</script>

<template>
    <Head :title="isEditing ? 'Edit warehouse' : 'New warehouse'" />
    <PageHeader :title="isEditing ? 'Edit warehouse' : 'New warehouse'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/warehouses">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <div class="card grid gap-4 p-5 sm:grid-cols-2">
                <FormInput v-model="form.name" label="Warehouse name" class="sm:col-span-2" :error="form.errors.name" required />
                <FormInput v-model="form.code" label="Code" hint="Short unique code, e.g. DHK-01. Letters, numbers and dashes." :error="form.errors.code" required />
                <FormInput v-model="form.contact_person" label="Contact person" :error="form.errors.contact_person" />
                <FormInput v-model="form.phone" type="tel" label="Phone" :error="form.errors.phone" />
                <FormInput v-model="form.email" type="email" label="Email" :error="form.errors.email" />
            </div>
            <div class="card grid gap-4 p-5 sm:grid-cols-2">
                <FormInput v-model="form.address" label="Address" class="sm:col-span-2" :error="form.errors.address" />
                <FormInput v-model="form.city" label="City" :error="form.errors.city" />
                <FormInput v-model="form.country" label="Country code" hint="Two letters, e.g. BD." :error="form.errors.country" required />
            </div>
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <FormSelect
                    v-model="form.status"
                    label="Status"
                    :disabled="isDefault"
                    :options="[
                        { value: 1, label: 'Active' },
                        { value: 0, label: 'Inactive' },
                    ]"
                    :error="form.errors.status"
                />
                <FormCheckbox
                    v-model="form.is_default"
                    label="Default warehouse"
                    :description="isDefault ? 'To change it, make another warehouse the default.' : 'Quantities entered on the product form go here.'"
                    :disabled="isDefault"
                />
                <p v-if="form.errors.is_default" class="form-error">{{ form.errors.is_default }}</p>
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create warehouse' }}</AppButton>
        </div>
    </form>
</template>
