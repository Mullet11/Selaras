<script setup lang="ts">
import StockBadge from '@/components/StockBadge.vue';
import { Button } from '@/components/ui/button';
import { formatNumber, formatRelative } from '@/composables/useFormat';
import { marketplaceStyle, shortMarketplaceName } from '@/composables/useMarketplace';
import { stockStatus } from '@/composables/useStockStatus';
import type { MarketplaceOption, StockRow } from '@/types';
import { useNow } from '@vueuse/core';
import { CircleCheck, RefreshCw } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

/**
 * Jalur Sinkron (design.md §6.1): stok pusat di tengah, tiga jalur toko di kanan.
 * Jalur yang angkanya beda dari pusat diberi latar kuning lembut, garis bawah, dan ikon ↻.
 */
const props = defineProps<{
    row: StockRow;
    marketplaces: MarketplaceOption[];
    canManage: boolean;
}>();

defineEmits<{ restock: [row: StockRow]; adjust: [row: StockRow] }>();

const now = useNow({ interval: 1000 });

const barClass = {
    aman: 'bg-status-aman-bar',
    menipis: 'bg-status-menipis-bar',
    habis: 'bg-status-habis-bar',
};
const status = computed(() => stockStatus(props.row.quantity, props.row.min_stock));

const lanes = computed(() =>
    props.marketplaces.map((m) => {
        const listing = props.row.listings.find((l) => l.marketplace_id === m.id);
        return {
            marketplace: m,
            style: marketplaceStyle(m.code),
            qty: listing?.synced_qty ?? null,
            listed: listing?.is_listed ?? false,
            behind: listing !== undefined && listing.synced_qty !== props.row.quantity,
        };
    }),
);

const behindCount = computed(() => lanes.value.filter((l) => l.behind).length);
const lastSync = computed(() => {
    const times = props.row.listings.map((l) => l.synced_at).filter((t): t is string => !!t);
    return times.sort().at(-1) ?? null;
});

// Kedipkan angka pusat sekali saat nilainya berubah
const flashing = ref(false);
watch(
    () => props.row.quantity,
    () => {
        flashing.value = false;
        requestAnimationFrame(() => (flashing.value = true));
        setTimeout(() => (flashing.value = false), 650);
    },
);
</script>

<template>
    <li class="relative flex flex-col gap-3 overflow-hidden border-b border-line bg-surface py-3 pl-5 pr-3 last:border-0 lg:flex-row lg:items-center lg:gap-4">
        <!-- Blok label rak: warna status stok -->
        <span class="absolute inset-y-0 left-0 w-1.5" :class="barClass[status]" aria-hidden="true" />

        <!-- Baris 1 (HP) / kiri (desktop): nama, SKU, angka pusat -->
        <div class="flex min-w-0 flex-1 items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="truncate font-semibold text-ink">{{ row.name }}</p>
                <p class="flex flex-wrap items-center gap-2 text-sm text-ink-muted">
                    <span>SKU {{ row.sku }}</span>
                    <StockBadge :quantity="row.quantity" :min-stock="row.min_stock" />
                </p>
            </div>
            <div class="shrink-0 text-right">
                <span class="block text-xs font-semibold text-ink-muted">Pusat</span>
                <span class="block rounded px-1 text-stock tabular-nums text-ink" :class="{ 'motion-safe:animate-flash': flashing }">
                    {{ formatNumber(row.quantity) }}
                </span>
            </div>
        </div>

        <!-- Baris 2 (HP) / kanan (desktop): tiga jalur toko -->
        <div class="grid grid-cols-3 gap-2 lg:w-64">
            <div
                v-for="lane in lanes"
                :key="lane.marketplace.id"
                class="flex items-center justify-between gap-1 rounded-md border border-line px-2 py-1.5"
                :class="lane.behind ? 'border-b-[3px] border-b-sasirangan-400 bg-sasirangan-50' : ''"
            >
                <span
                    class="inline-flex size-5 items-center justify-center rounded text-xs font-semibold text-white"
                    :class="lane.style.bg"
                    :title="lane.marketplace.name"
                    aria-hidden="true"
                >
                    {{ lane.style.initial }}
                </span>
                <span class="sr-only">{{ shortMarketplaceName(lane.marketplace.name) }}:</span>
                <span class="inline-flex items-center gap-0.5 font-semibold tabular-nums" :class="lane.listed ? 'text-ink' : 'text-ink-muted line-through'">
                    {{ lane.qty === null ? '—' : formatNumber(lane.qty) }}
                    <RefreshCw v-if="lane.behind" class="size-3.5 text-status-menipis-fg" aria-hidden="true" />
                    <span v-if="lane.behind" class="sr-only">(tertinggal)</span>
                    <span v-if="!lane.listed" class="sr-only">(tidak tayang)</span>
                </span>
            </div>
        </div>

        <!-- Ujung: status sinkron gabungan + aksi -->
        <div class="flex items-center justify-between gap-3 lg:w-auto lg:flex-col lg:items-end lg:justify-center">
            <div class="text-sm lg:text-right">
                <p v-if="behindCount === 0" class="inline-flex items-center gap-1 font-semibold text-status-aman-fg">
                    <CircleCheck class="size-4" aria-hidden="true" /> Selaras
                </p>
                <p v-else class="inline-flex items-center gap-1 font-semibold text-status-sinkron-fg">
                    <RefreshCw class="size-4" aria-hidden="true" /> {{ behindCount }} toko tertinggal
                </p>
                <p class="text-xs text-ink-muted">Sinkron {{ formatRelative(lastSync, now.getTime()) }}</p>
            </div>
            <div v-if="canManage" class="flex gap-2">
                <Button size="sm" variant="outline" @click="$emit('adjust', row)">Sesuaikan</Button>
                <Button size="sm" @click="$emit('restock', row)">Restok</Button>
            </div>
        </div>
    </li>
</template>
