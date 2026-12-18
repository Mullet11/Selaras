<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import type { OrderStatus } from '@/types';

/** Status pesanan (Figma): Selesai hijau, Diretur kuning, Dibatalkan merah. */
defineProps<{ status: OrderStatus; label: string }>();

const tone = { completed: 'green', returned: 'yellow', cancelled: 'red' } as const;
</script>

<template>
    <StatusBadge :tone="tone[status]">{{ label }}</StatusBadge>
</template>
