<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/** Navigasi halaman dari paginator Laravel (meta.links). */
interface PageLink {
    url: string | null;
    label: string;
    active: boolean;
}

defineProps<{ links: PageLink[] }>();

// Label bawaan Laravel memakai HTML entity (&laquo;) dan teks Inggris; ganti dengan teks biasa
function label(raw: string): string {
    if (raw.includes('Previous') || raw.includes('&laquo;')) return '‹ Sebelumnya';
    if (raw.includes('Next') || raw.includes('&raquo;')) return 'Berikutnya ›';
    return raw;
}
</script>

<template>
    <nav v-if="links.length > 3" aria-label="Halaman" class="mt-4 flex flex-wrap items-center justify-center gap-1">
        <template v-for="(link, i) in links" :key="i">
            <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                preserve-state
                class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-md px-3 text-sm"
                :class="link.active ? 'bg-daun-700 font-semibold text-white' : 'text-ink hover:bg-daun-50'"
                :aria-current="link.active ? 'page' : undefined"
            >
                {{ label(link.label) }}
            </Link>
            <span v-else class="inline-flex min-h-10 items-center px-3 text-sm text-ink-muted/60">{{ label(link.label) }}</span>
        </template>
    </nav>
</template>
