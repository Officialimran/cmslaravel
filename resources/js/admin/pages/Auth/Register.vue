<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';

defineProps<{ enabled: boolean }>();

const form = useForm({ name: '', email: '', phone: '', password: '', password_confirmation: '' });

function submit(): void {
    form.post('/admin/register', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <Head title="Request access" />

    <h2 class="mb-1 text-lg font-semibold text-slate-900">Request admin access</h2>
    <p class="mb-6 text-sm text-slate-500">New accounts stay inactive until a Super Admin approves them and assigns a role.</p>

    <div v-if="!enabled" class="mb-4 rounded-lg bg-amber-50 p-4 text-sm text-amber-800">
        Admin self-registration is disabled. Ask an existing administrator to create an account for you.
    </div>

    <form v-else class="space-y-4" novalidate @submit.prevent="submit">
        <FormInput v-model="form.name" label="Full name" autocomplete="name" :error="form.errors.name" required />
        <FormInput v-model="form.email" label="Email" type="email" autocomplete="email" :error="form.errors.email" required />
        <FormInput v-model="form.phone" label="Phone" type="tel" autocomplete="tel" :error="form.errors.phone" />
        <FormInput
            v-model="form.password"
            label="Password"
            type="password"
            autocomplete="new-password"
            hint="At least 8 characters with upper and lower case letters and a number."
            :error="form.errors.password"
            required
        />
        <FormInput v-model="form.password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
        <AppButton type="submit" class="w-full" :loading="form.processing">Submit request</AppButton>
    </form>

    <p class="mt-6 text-center text-sm text-slate-500">
        Already have an account?
        <Link href="/admin/login" class="font-medium text-indigo-600 hover:text-indigo-500">Sign in</Link>
    </p>
</template>
