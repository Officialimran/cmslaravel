<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import MediaBrowser from '@admin/components/media/MediaBrowser.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
</script>

<template>
    <Head title="Media Library" />
    <PageHeader title="Media Library" description="Upload, organise and reuse images, documents and videos across the website." />

    <MediaBrowser />
</template>
