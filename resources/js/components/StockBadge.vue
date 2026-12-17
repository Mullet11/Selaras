<script setup lang="ts">
import { stockStatus, stockStatusLabel } from '@/composables/useStockStatus';
import { CircleAlert, CircleCheck, CircleX, RefreshCw } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Badge status stok. Status selalu ikon + teks, tidak hanya warna (design.md §3.3, §6.5).
 * `outOfSync` dipakai di halaman Marketplace bila stok toko ≠ stok pusat.
 */
const props = defineProps<{
    quantity: number;
    minStock: number;
    outOfSync?: boolean;
}>();

const status = computed(() => stockStatus(props.quantity, props.minStock));

const styles = {
    aman: { class: 'bg-status-aman-bg text-status-aman-fg', icon: CircleCheck },
    menipis: { class: 'bg-status-menipis-bg text-status-menipis-fg', icon: CircleAlert },
    habis: { class: 'bg-status-habis-bg text-status-habis-fg', icon: CircleX },
};

const view = computed(() =>
    props.outOfSync
        ? { class: 'bg-status-sinkron-bg text-status-sinkron-fg', icon: RefreshCw, label: 'Belum sinkron' }
        : { ...styles[status.value], label: stockStatusLabel[status.value] },
);
</script>

<template>
    <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="view.class">
        <component :is="view.icon" class="size-3.5" aria-hidden="true" />
        {{ view.label }}
    </span>
</template>
