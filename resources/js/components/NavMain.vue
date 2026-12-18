<script setup lang="ts">
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

defineProps<{
    items: NavItem[];
}>();

const page = usePage();

/** Menu aktif: URL sama persis (dasbor) atau diawali alamat menu (contoh /products/create). */
function isActive(href: string): boolean {
    const path = page.url.split('?')[0];
    return href === '/' ? path === '/' : path === href || path.startsWith(href + '/');
}
</script>

<template>
    <nav aria-label="Menu utama">
        <SidebarMenu class="gap-1">
            <SidebarMenuItem v-for="item in items" :key="item.href">
                <SidebarMenuButton
                    as-child
                    :is-active="isActive(item.href)"
                    :tooltip="item.title"
                    class="h-auto gap-3 px-3 py-2 text-[13px] font-semibold leading-[18px] text-white/90 hover:bg-white/10 hover:text-white focus-visible:ring-white/70 active:bg-daun-700 active:text-white data-[active=true]:bg-daun-700 data-[active=true]:font-semibold data-[active=true]:text-white [&>svg]:size-5"
                >
                    <Link :href="item.href" :aria-current="isActive(item.href) ? 'page' : undefined">
                        <component :is="item.icon" aria-hidden="true" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </nav>
</template>
