<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const appName = computed(() => page.props.app.name);
</script>

<template>
    <div class="flex min-h-full items-center justify-center bg-linear-to-br from-slate-50 to-indigo-50 px-4 py-12">
        <div class="w-full max-w-md">
            <div class="mb-8 text-center">
                <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-indigo-600 text-lg font-bold text-white">
                    {{ appName.charAt(0) }}
                </div>
                <h1 class="text-xl font-semibold text-slate-900">{{ appName }} Admin</h1>
            </div>
            <div class="card p-6 sm:p-8">
                <slot />
            </div>
        </div>
    </div>
</template>
