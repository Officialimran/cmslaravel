<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDateTime } from '@admin/lib/format';

const { auth, admin, isSuperAdmin, permissions } = usePermissions();

const profile = useForm({
    name: admin.value?.name ?? '',
    email: admin.value?.email ?? '',
    phone: admin.value?.phone ?? '',
});

const password = useForm({ current_password: '', password: '', password_confirmation: '' });

function saveProfile(): void {
    profile.put('/admin/profile', { preserveScroll: true });
}

function savePassword(): void {
    password.put('/admin/profile/password', {
        preserveScroll: true,
        onSuccess: () => password.reset(),
        onError: () => password.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="My profile" />
    <PageHeader title="My profile" description="Manage your admin account details and password." />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card p-5">
            <div class="flex items-center gap-3">
                <div class="flex size-12 items-center justify-center rounded-full bg-indigo-100 text-lg font-semibold text-indigo-700">
                    {{ admin?.name.charAt(0).toUpperCase() }}
                </div>
                <div>
                    <p class="font-semibold text-slate-900">{{ admin?.name }}</p>
                    <p class="text-sm text-slate-500">{{ admin?.email }}</p>
                </div>
            </div>
            <dl class="mt-5 space-y-3 text-sm">
                <div>
                    <dt class="text-slate-500">Roles</dt>
                    <dd class="mt-1 flex flex-wrap gap-1">
                        <AppBadge v-for="role in auth?.roles" :key="role" color="indigo">{{ role }}</AppBadge>
                        <span v-if="!auth?.roles.length" class="text-slate-400">None</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-slate-500">Permissions</dt>
                    <dd class="mt-1 text-slate-800">{{ isSuperAdmin ? 'All (Super Admin)' : permissions.size }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Last sign-in</dt>
                    <dd class="mt-1 text-slate-800">{{ formatDateTime(admin?.last_login_at) }}</dd>
                </div>
            </dl>
        </div>

        <div class="space-y-6 lg:col-span-2">
            <form class="card space-y-4 p-5" novalidate @submit.prevent="saveProfile">
                <h2 class="font-semibold text-slate-900">Account details</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormInput v-model="profile.name" label="Name" :error="profile.errors.name" required />
                    <FormInput v-model="profile.email" label="Email" type="email" :error="profile.errors.email" required />
                    <FormInput v-model="profile.phone" label="Phone" type="tel" :error="profile.errors.phone" />
                </div>
                <div class="flex justify-end">
                    <AppButton type="submit" :loading="profile.processing">Save details</AppButton>
                </div>
            </form>

            <form class="card space-y-4 p-5" novalidate @submit.prevent="savePassword">
                <div>
                    <h2 class="font-semibold text-slate-900">Change password</h2>
                    <p class="text-sm text-slate-500">You stay signed in here; other browsers and API tokens are signed out.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <FormInput
                        v-model="password.current_password"
                        label="Current password"
                        type="password"
                        autocomplete="current-password"
                        :error="password.errors.current_password"
                        required
                    />
                    <FormInput v-model="password.password" label="New password" type="password" autocomplete="new-password" :error="password.errors.password" required />
                    <FormInput v-model="password.password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
                </div>
                <div class="flex justify-end">
                    <AppButton type="submit" :loading="password.processing">Update password</AppButton>
                </div>
            </form>
        </div>
    </div>
</template>
