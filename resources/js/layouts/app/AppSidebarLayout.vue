<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import Toast from '@/components/Toast.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="bg-canvas">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <main class="mx-auto w-full max-w-[1280px] flex-1 p-4 lg:p-6">
                <slot />
            </main>
        </AppContent>
        <Toast />
    </AppShell>
</template>
