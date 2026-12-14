<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import type { Customer, CustomerGroupOption, UserStatus } from '@admin/types';

const props = defineProps<{ customer: Customer | null; groups: CustomerGroupOption[]; defaultGroupId: number | null }>();

const isEditing = computed(() => props.customer !== null);

const form = useForm({
    name: props.customer?.name ?? '',
    email: props.customer?.email ?? '',
    phone: props.customer?.phone ?? '',
    status: (props.customer?.status ?? 'active') as UserStatus,
    customer_group_id: (props.customer ? props.customer.customer_group_id : props.defaultGroupId) ?? ('' as number | ''),
    password: '',
    password_confirmation: '',
});

const backUrl = computed(() => (props.customer ? `/admin/customers/${props.customer.id}` : '/admin/customers'));

function submit(): void {
    form.transform((data) => ({ ...data, customer_group_id: data.customer_group_id === '' ? null : data.customer_group_id }));

    if (props.customer) {
        form.put(`/admin/customers/${props.customer.id}`);
    } else {
        form.post('/admin/customers');
    }
}
</script>

<template>
    <Head :title="isEditing ? 'Edit customer' : 'Add customer'" />
    <PageHeader :title="isEditing ? `Edit ${customer?.name}` : 'Add customer'">
        <template #actions>
            <AppButton variant="secondary" :href="backUrl">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <div class="card grid gap-4 p-5 sm:grid-cols-2">
                <FormInput v-model="form.name" label="Full name" class="sm:col-span-2" :error="form.errors.name" required />
                <FormInput v-model="form.email" type="email" label="Email" :error="form.errors.email" required />
                <FormInput v-model="form.phone" type="tel" label="Phone" :error="form.errors.phone" />
            </div>
            <div class="card grid gap-4 p-5 sm:grid-cols-2">
                <p class="text-sm text-slate-600 sm:col-span-2">
                    {{ isEditing ? 'Leave blank to keep the current password. Changing it signs the customer out everywhere.' : 'The customer signs in to the store with this password.' }}
                </p>
                <FormInput v-model="form.password" type="password" label="Password" autocomplete="new-password" :error="form.errors.password" :required="!isEditing" />
                <FormInput v-model="form.password_confirmation" type="password" label="Confirm password" autocomplete="new-password" :required="!isEditing" />
            </div>
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <FormSelect
                    v-model="form.status"
                    label="Account status"
                    :options="[
                        { value: 'active', label: 'Active' },
                        { value: 'inactive', label: 'Inactive' },
                        { value: 'banned', label: 'Banned' },
                    ]"
                    :error="form.errors.status"
                />
                <FormSelect
                    v-model="form.customer_group_id"
                    label="Customer group"
                    :options="[{ value: '', label: 'No group' }, ...groups.map((g) => ({ value: g.id, label: g.status ? g.name : `${g.name} (inactive)` }))]"
                    :error="form.errors.customer_group_id"
                />
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create customer' }}</AppButton>
        </div>
    </form>
</template>
