<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { BarChart3, History, LayoutGrid, Package, Receipt, ShoppingCart, Store, Users, Warehouse } from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<SharedData>();

/**
 * Menu sesuai urutan design.md. `show` memakai flag `can` dari server:
 * menu disembunyikan bila tidak berhak, tetapi route tetap dijaga Policy di server.
 */
const mainNavItems = computed<NavItem[]>(() => {
    const can = page.props.auth.can;

    const items: (NavItem & { show: boolean })[] = [
        { title: 'Dasbor', href: '/', icon: LayoutGrid, show: true },
        { title: 'Produk', href: '/products', icon: Package, show: true },
        { title: 'Stok Pusat', href: '/stock', icon: Warehouse, show: true },
        { title: 'Marketplace', href: '/marketplaces', icon: Store, show: true },
        { title: 'Simulasi Pesanan', href: '/simulation', icon: ShoppingCart, show: true },
        { title: 'Pesanan', href: '/orders', icon: Receipt, show: true },
        { title: 'Audit Log', href: '/audit-log', icon: History, show: !!can?.viewAudit },
        { title: 'Pengguna', href: '/users', icon: Users, show: !!can?.manageUsers },
        { title: 'Laporan', href: '/reports', icon: BarChart3, show: !!can?.viewReports },
    ];

    return items.filter((item) => item.show);
});</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="route('dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
