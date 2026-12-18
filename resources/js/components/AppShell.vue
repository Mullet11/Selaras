<script setup lang="ts">
import { SidebarProvider } from '@/components/ui/sidebar';
import { onMounted, ref } from 'vue';

interface Props {
    variant?: 'header' | 'sidebar';
}

defineProps<Props>();

const isOpen = ref(true);

onMounted(() => {
    // Desktop (≥ 1024px): sidebar terbuka. Tablet: hanya ikon (design.md §7).
    // HP (< 768px) memakai menu laci (sheet) bawaan komponen sidebar.
    // Pilihan pengguna (tombol buka/tutup) disimpan dan dipakai lagi.
    // Desktop selalu terbuka (tidak ada tombol buka/tutup di desktop, sesuai Figma).
    const saved = localStorage.getItem('sidebar');
    isOpen.value = window.innerWidth >= 1024 ? true : saved !== null ? saved === 'true' : false;
});

const handleSidebarChange = (open: boolean) => {
    isOpen.value = open;
    localStorage.setItem('sidebar', String(open));
};
</script>

<template>
    <div v-if="variant === 'header'" class="flex min-h-screen w-full flex-col">
        <slot />
    </div>
    <SidebarProvider v-else :default-open="isOpen" :open="isOpen" @update:open="handleSidebarChange">
        <slot />
    </SidebarProvider>
</template>
