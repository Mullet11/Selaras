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
        <AppContent variant="sidebar" class="min-w-0 bg-canvas text-ink">
            <!-- Topbar hanya di bawah lg (HP/tablet). Desktop: judul halaman ada di area konten (Figma). -->
            <AppSidebarHeader :breadcrumbs="breadcrumbs" class="lg:hidden" />
            <div class="mx-auto flex w-full min-w-0 max-w-[1280px] flex-1 flex-col gap-6 p-4 lg:p-6">
                <slot />
            </div>
        </AppContent>
        <Toast />
    </AppShell>
</template>
