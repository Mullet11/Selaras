<script setup lang="ts">
import { formatNumber } from '@/composables/useFormat';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Kartu angka ringkasan (Figma): label 13px, angka 39px bold.
 * Varian menipis/habis memakai strip kiri 8px. `size="sm"` untuk angka 25px (Laporan).
 * `value` boleh teks yang sudah diformat (contoh "Rp14.820.000").
 */
const props = withDefaults(
    defineProps<{ label: string; value: number | string; tone?: 'default' | 'menipis' | 'habis'; href?: string; hint?: string; size?: 'default' | 'sm' }>(),
    { tone: 'default', size: 'default' },
);

const display = computed(() => (typeof props.value === 'number' ? formatNumber(props.value) : props.value));
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        class="relative flex flex-col gap-2 overflow-hidden rounded-lg border border-line bg-surface transition-colors"
        :class="[
            tone === 'default' ? 'p-[25px]' : 'py-6 pl-8 pr-6',
            href ? 'hover:border-line-strong focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus' : '',
        ]"
    >
        <span
            v-if="tone !== 'default'"
            class="absolute inset-y-0 left-0 w-2"
            :class="tone === 'menipis' ? 'bg-status-menipis-bar' : 'bg-status-habis-bar'"
            aria-hidden="true"
        />
        <span class="text-[13px] font-semibold leading-[18px] text-ink-muted">{{ label }}</span>
        <span
            class="font-bold tabular-nums text-ink"
            :class="size === 'sm' ? 'text-[25px] leading-8 tracking-[-0.25px]' : 'text-[39px] leading-[44px] tracking-[-0.5px]'"
            >{{ display }}</span
        >
        <span v-if="hint" class="text-sm text-ink-muted">{{ hint }}</span>
    </component>
</template>
