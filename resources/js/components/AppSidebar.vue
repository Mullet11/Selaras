<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { Archive, ArrowLeftRight, BarChart3, BookOpen, LayoutGrid, ReceiptText, ScanBarcode, Store, Users } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage<SharedData>();

/**
 * Menu sesuai urutan design.md. `show` memakai flag `can` dari server:
 * menu disembunyikan bila tidak berhak, tetapi route tetap dijaga Policy di server.
 */
const mainNavItems = computed<NavItem[]>(() => {
    const can = page.props.auth.can;

    const items: (NavItem & { show: boolean })[] = [
        { title: 'Dasbor', href: '/', icon: LayoutGrid, show: true },
        { title: 'Produk', href: '/products', icon: Archive, show: true },
        { title: 'Stok Pusat', href: '/stock', icon: ArrowLeftRight, show: true },
        { title: 'Marketplace', href: '/marketplaces', icon: Store, show: true },
        { title: 'Simulasi Pesanan', href: '/simulation', icon: ScanBarcode, show: true },
        { title: 'Pesanan', href: '/orders', icon: ReceiptText, show: true },
        { title: 'Audit Log', href: '/audit-log', icon: BookOpen, show: !!can?.viewAudit },
        { title: 'Pengguna', href: '/users', icon: Users, show: !!can?.manageUsers },
        { title: 'Laporan', href: '/reports', icon: BarChart3, show: !!can?.viewReports },
    ];

    return items.filter((item) => item.show);
});
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar" class="border-r-0">
        <div class="flex h-full flex-col justify-between gap-6 p-4 group-data-[collapsible=icon]:p-2">
            <div class="flex min-h-0 flex-col gap-6">
                <SidebarHeader class="p-0">
                    <Link
                        :href="route('dashboard')"
                        aria-label="SELARAS, Toko Kirana: ke Dasbor"
                        class="block rounded-md px-2 py-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/70 group-data-[collapsible=icon]:px-0 group-data-[collapsible=icon]:text-center"
                    >
                        <span class="block text-lg font-bold leading-[26px] text-white group-data-[collapsible=icon]:hidden">SELARAS</span>
                        <span class="block text-sm text-white/80 group-data-[collapsible=icon]:hidden">Toko Kirana</span>
                        <span class="hidden text-base font-bold text-white group-data-[collapsible=icon]:block" aria-hidden="true">S</span>
                    </Link>
                </SidebarHeader>

                <SidebarContent>
                    <NavMain :items="mainNavItems" />
                </SidebarContent>
            </div>

            <SidebarFooter class="p-0">
                <NavUser />
            </SidebarFooter>
        </div>
    </Sidebar>
    <slot />
</template>
