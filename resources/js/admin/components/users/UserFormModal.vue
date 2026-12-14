<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import type { User, UserStatus } from '@admin/types';

const props = defineProps<{ user: User | null; roles: string[] }>();
const open = defineModel<boolean>('open', { required: true });

const isEditing = computed(() => props.user !== null);

const statusOptions: { value: UserStatus; label: string }[] = [
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
    { value: 'banned', label: 'Banned' },
];

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    status: 'active' as UserStatus,
    roles: ['Customer'] as string[],
});

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    form.reset();
    form.clearErrors();

    if (props.user) {
        form.name = props.user.name;
        form.email = props.user.email;
        form.phone = props.user.phone ?? '';
        form.status = props.user.status;
        form.roles = [...(props.user.roles ?? [])];
    }
});

function submit(): void {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };

    form.transform((data) => (data.password ? data : { ...data, password: undefined, password_confirmation: undefined }));

    if (props.user) {
        form.put(`/admin/users/${props.user.id}`, options);
    } else {
        form.post('/admin/users', options);
    }
}
</script>

<template>
    <AppModal v-model:open="open" :title="isEditing ? 'Edit user' : 'New user'" size="lg">
        <form id="user-form" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="submit">
            <FormInput v-model="form.name" label="Name" :error="form.errors.name" required />
            <FormInput v-model="form.email" label="Email" type="email" :error="form.errors.email" required />
            <FormInput v-model="form.phone" label="Phone" type="tel" :error="form.errors.phone" />
            <FormSelect v-model="form.status" label="Status" :options="statusOptions" :error="form.errors.status" />
            <FormInput
                v-model="form.password"
                :label="isEditing ? 'New password' : 'Password'"
                type="password"
                autocomplete="new-password"
                :hint="isEditing ? 'Leave blank to keep the current password.' : undefined"
                :error="form.errors.password"
                :required="!isEditing"
            />
            <FormInput v-model="form.password_confirmation" label="Confirm password" type="password" autocomplete="new-password" />

            <fieldset class="sm:col-span-2">
                <legend class="form-label">Roles</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label v-for="role in roles" :key="role" class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <input v-model="form.roles" type="checkbox" :value="role" class="size-4 rounded border-slate-300 text-indigo-600" />
                        {{ role }}
                    </label>
                </div>
                <p v-if="form.errors.roles" class="form-error">{{ form.errors.roles }}</p>
            </fieldset>
        </form>

        <template #footer>
            <AppButton variant="secondary" @click="open = false">Cancel</AppButton>
            <AppButton type="submit" form="user-form" :loading="form.processing">Save</AppButton>
        </template>
    </AppModal>
</template>
