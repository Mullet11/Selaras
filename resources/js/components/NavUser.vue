<script setup lang="ts">
import { type SharedData, type User } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { LogOut } from 'lucide-vue-next';
import { computed } from 'vue';

/** Profil di bawah sidebar: nama + badge peran, tautan pengaturan akun, dan tombol Keluar. */
const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user as User);
</script>

<template>
    <div class="flex flex-col gap-3 border-t border-white/20 px-2 pt-[17px] group-data-[collapsible=icon]:px-0">
        <div class="flex items-center justify-between gap-2 group-data-[collapsible=icon]:hidden">
            <Link
                :href="route('profile.edit')"
                class="min-w-0 truncate rounded text-base font-semibold text-white hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/70"
                title="Pengaturan akun"
            >
                {{ user.name }}
            </Link>
            <span class="shrink-0 rounded-full bg-daun-50 px-2 py-1 text-xs font-semibold leading-none text-daun-700">{{ user.role_label }}</span>
        </div>
        <Link
            :href="route('logout')"
            method="post"
            as="button"
            class="inline-flex items-center gap-2 self-start rounded text-[13px] font-semibold text-white/80 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/70 group-data-[collapsible=icon]:self-center"
        >
            <LogOut class="size-[18px]" aria-hidden="true" />
            <span class="group-data-[collapsible=icon]:sr-only">Keluar</span>
        </Link>
    </div>
</template>
