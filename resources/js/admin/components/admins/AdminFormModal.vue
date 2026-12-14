<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import type { Admin } from '@admin/types';

const props = defineProps<{ admin: Admin | null; assignableRoles: string[] }>();
const open = defineModel<boolean>('open', { required: true });

const { admin: currentAdmin } = usePermissions();
const isEditing = computed(() => props.admin !== null);
const isSelf = computed(() => props.admin?.id === currentAdmin.value?.id);

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    is_active: true,
    roles: [] as string[],
});

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    form.reset();
    form.clearErrors();

    if (props.admin) {
        form.name = props.admin.name;
        form.email = props.admin.email;
        form.phone = props.admin.phone ?? '';
        form.is_active = props.admin.is_active;
        form.roles = [...(props.admin.roles ?? [])];
    }
});

function submit(): void {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };

    // Blank password on edit = keep the current one.
    form.transform((data) => (data.password ? data : { ...data, password: undefined, password_confirmation: undefined }));

    if (props.admin) {
        form.put(`/admin/admins/${props.admin.id}`, options);
    } else {
        form.post('/admin/admins', options);
    }
}
</script>

<template>
    <AppModal v-model:open="open" :title="isEditing ? 'Edit admin' : 'New admin'" size="lg">
        <form id="admin-form" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="submit">
            <FormInput v-model="form.name" label="Name" :error="form.errors.name" required />
            <FormInput v-model="form.email" label="Email" type="email" :error="form.errors.email" required />
            <FormInput v-model="form.phone" label="Phone" type="tel" :error="form.errors.phone" />
            <div class="hidden sm:block" />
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
                    <label v-for="role in assignableRoles" :key="role" class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <input v-model="form.roles" type="checkbox" :value="role" class="size-4 rounded border-slate-300 text-indigo-600" />
                        {{ role }}
                    </label>
                </div>
                <p v-if="form.errors.roles" class="form-error">{{ form.errors.roles }}</p>
            </fieldset>

            <div class="sm:col-span-2">
                <FormCheckbox
                    v-model="form.is_active"
                    label="Active"
                    :disabled="isSelf"
                    :description="isSelf ? 'You cannot deactivate your own account.' : 'Inactive admins cannot sign in and are signed out immediately.'"
                />
            </div>
        </form>

        <template #footer>
            <AppButton variant="secondary" @click="open = false">Cancel</AppButton>
            <AppButton type="submit" form="admin-form" :loading="form.processing">Save</AppButton>
        </template>
    </AppModal>
</template>
