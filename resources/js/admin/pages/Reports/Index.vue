<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import type { ReportSection } from '@admin/types';

defineProps<{ sections: ReportSection[] }>();
</script>

<template>
    <Head title="Reports" />
    <PageHeader title="Reports" description="Pick a report, choose the dates and download it as CSV, Excel or PDF. Every figure is calculated from your orders, payments and stock." />

    <div v-if="sections.length" class="space-y-8">
        <section v-for="section in sections" :key="section.section">
            <h2 class="mb-3 text-xs font-semibold tracking-wide text-slate-500 uppercase">{{ section.section }}</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Link
                    v-for="report in section.reports"
                    :key="report.key"
                    :href="`/admin/reports/${report.key}`"
                    class="card group flex items-start gap-3 p-4 transition hover:border-indigo-200 hover:shadow-md"
                >
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600"><AppIcon name="chart" class="size-5" /></span>
                    <span class="min-w-0">
                        <span class="block font-medium text-slate-900 group-hover:text-indigo-600">{{ report.title }}</span>
                        <span class="mt-0.5 block text-sm text-slate-500">{{ report.description }}</span>
                    </span>
                </Link>
            </div>
        </section>
    </div>
    <div v-else class="card p-10 text-center text-sm text-slate-500">You do not have access to any reports.</div>
</template>
