<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';

const props = defineProps<{ status: number }>();

const content = computed(
    () =>
        ({
            403: { title: 'Access denied', message: 'Your role does not include permission to view this page. Contact a Super Admin if you need access.' },
            404: { title: 'Page not found', message: 'The page you are looking for does not exist or was removed.' },
            500: { title: 'Server error', message: 'Something went wrong on our side. Please try again.' },
            503: { title: 'Service unavailable', message: 'The site is temporarily down for maintenance. Please check back soon.' },
        })[props.status] ?? { title: 'Error', message: 'An unexpected error occurred.' },
);
</script>

<template>
    <Head :title="content.title" />
    <div class="flex min-h-[60vh] items-center justify-center p-6">
        <div class="card mx-auto max-w-lg p-10 text-center">
            <div class="mx-auto mb-4 flex size-12 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                <AppIcon :name="status === 403 ? 'lock' : 'alert'" />
            </div>
            <p class="text-sm font-semibold text-indigo-600">{{ status }}</p>
            <h1 class="mt-1 text-lg font-semibold text-slate-900">{{ content.title }}</h1>
            <p class="mt-2 text-sm text-slate-500">{{ content.message }}</p>
            <AppButton class="mt-6" href="/admin">Go to the admin home</AppButton>
        </div>
    </div>
</template>
