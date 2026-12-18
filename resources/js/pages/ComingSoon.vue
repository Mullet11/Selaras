<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import { Hammer } from 'lucide-vue-next';

/** Halaman sementara untuk modul yang dibangun di Fase 5. Route-nya sudah dijaga Policy. */
const props = defineProps<{
    title: string;
}>();

const breadcrumbs = [{ title: props.title, href: '#' }];
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader :title="title" />
        <EmptyState :icon="Hammer" title="Segera hadir" description="Halaman ini sedang dibangun dan akan tersedia di tahap berikutnya." />
    </AppLayout>
</template>
