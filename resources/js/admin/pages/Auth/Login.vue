<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';

defineProps<{ canRegister: boolean }>();

const form = useForm({ email: '', password: '', remember: false });

function submit(): void {
    form.post('/admin/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Sign in" />

    <h2 class="mb-1 text-lg font-semibold text-slate-900">Sign in to the admin panel</h2>
    <p class="mb-6 text-sm text-slate-500">Administrator accounts only.</p>

    <form class="space-y-4" novalidate @submit.prevent="submit">
        <FormInput v-model="form.email" label="Email" type="email" autocomplete="username" :error="form.errors.email" required />
        <FormInput v-model="form.password" label="Password" type="password" autocomplete="current-password" :error="form.errors.password" required />
        <FormCheckbox v-model="form.remember" label="Keep me signed in on this device" />
        <AppButton type="submit" class="w-full" :loading="form.processing">Sign in</AppButton>
    </form>

    <p v-if="canRegister" class="mt-6 text-center text-sm text-slate-500">
        Need an account?
        <Link href="/admin/register" class="font-medium text-indigo-600 hover:text-indigo-500">Request access</Link>
    </p>
</template>
