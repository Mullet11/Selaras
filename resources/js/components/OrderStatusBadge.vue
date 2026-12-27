<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import type { OrderStatus } from '@/types';

/** Status pesanan: Aktif hijau, Perlu ditinjau kuning, Dibatalkan merah. */
defineProps<{ status: OrderStatus; label: string }>();

const tone = { completed: 'green', needs_review: 'yellow', cancelled: 'red' } as const;
</script>

<template>
    <StatusBadge :tone="tone[status]">{{ label }}</StatusBadge>
</template>
