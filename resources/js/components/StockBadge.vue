<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import { formatNumber } from '@/composables/useFormat';
import { stockStatus, stockStatusLabel } from '@/composables/useStockStatus';
import { computed } from 'vue';

/**
 * Badge status stok (Figma): pill berwarna + teks status, opsional diawali angka ("42 Aman").
 * `outOfSync` dipakai di halaman Marketplace bila stok toko ≠ stok pusat.
 */
const props = defineProps<{
    quantity: number;
    minStock: number;
    outOfSync?: boolean;
    showQty?: boolean;
}>();

const status = computed(() => stockStatus(props.quantity, props.minStock));
const tone = { aman: 'green', menipis: 'yellow', habis: 'red' } as const;
</script>

<template>
    <StatusBadge v-if="outOfSync" tone="blue">Belum sinkron</StatusBadge>
    <StatusBadge v-else :tone="tone[status]">
        <template v-if="showQty"><span class="tabular-nums">{{ formatNumber(quantity) }}</span>&nbsp;</template>{{ stockStatusLabel[status] }}
    </StatusBadge>
</template>
