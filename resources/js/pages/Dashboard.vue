<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/vue3';
import { LayoutGrid } from 'lucide-vue-next';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dasbor', href: '/' }];

const page = usePage<SharedData>();
</script>

<template>
    <Head title="Dasbor" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <h1 class="text-xl font-bold text-ink">Halo, {{ page.props.auth.user?.name }}</h1>
        <p class="mb-6 text-sm text-ink-muted">Anda masuk sebagai {{ page.props.auth.user?.role_label }}.</p>

        <EmptyState
            :icon="LayoutGrid"
            title="Ringkasan stok segera hadir"
            description="Kartu ringkasan, grafik penjualan per marketplace, dan daftar stok menipis akan tampil di sini."
        />
    </AppLayout>
</template>
