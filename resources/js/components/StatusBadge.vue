<script setup lang="ts">
/**
 * Badge pill (Figma): 12px semibold, px 12 py 4.
 * green = Aman/Tersinkron/Aktif, yellow = Menipis/Perlu ditinjau, red = Habis/Dibatalkan, blue = Penyesuaian/menunggu dikirim, neutral = Staf/Nonaktif.
 */
export type BadgeTone = 'green' | 'yellow' | 'red' | 'blue' | 'neutral';

withDefaults(defineProps<{ tone?: BadgeTone }>(), { tone: 'neutral' });

const tones: Record<BadgeTone, string> = {
    green: 'bg-status-aman-bg text-status-aman-fg',
    yellow: 'bg-status-menipis-bg text-status-menipis-fg',
    red: 'bg-status-habis-bg text-status-habis-fg',
    blue: 'bg-status-sinkron-bg text-status-sinkron-fg',
    neutral: 'bg-canvas text-ink',
};
</script>

<template>
    <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold leading-4" :class="tones[tone]">
        <slot />
    </span>
</template>
