<script setup lang="ts">
import ProductImage from '@/components/ProductImage.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatNumber, formatRelative } from '@/composables/useFormat';
import { marketplaceStyle, shortMarketplaceName } from '@/composables/useMarketplace';
import { stockStatus } from '@/composables/useStockStatus';
import type { MarketplaceOption, StockRow } from '@/types';
import { useNow } from '@vueuse/core';
import { Check, PackagePlus, Plus, RefreshCw, SlidersHorizontal } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

/**
 * Jalur Sinkron (Figma Stok Pusat): satu baris tabel per produk.
 * Strip status 8px | nama + SKU | Pusat | tiga jalur toko | status sinkron.
 * Jalur yang angkanya beda dari pusat diberi latar kuning lembut, garis bawah 3px, dan ikon ↻.
 * Baris bisa dipilih (untuk tombol di header halaman) dan punya aksi Restok/Sesuaikan sendiri.
 *
 * Desktop: kolom angka/status/aksi lebarnya tetap dan masing-masing di jalurnya sendiri (tidak bisa
 * saling menimpa); kolom nama yang menyusut (truncate). Di bawah xl tombol aksi jadi ikon saja.
 */
const props = defineProps<{
    row: StockRow;
    marketplaces: MarketplaceOption[];
    canManage: boolean;
    selected?: boolean;
}>();

defineEmits<{ select: [row: StockRow]; restock: [row: StockRow]; adjust: [row: StockRow] }>();

const now = useNow({ interval: 1000 });

const barClass = {
    aman: 'bg-status-aman-bar',
    menipis: 'bg-status-menipis-bar',
    habis: 'bg-status-habis-bar',
};
const qtyClass = {
    aman: 'text-ink',
    menipis: 'text-status-menipis-fg',
    habis: 'text-status-habis-fg',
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
    <li
        class="relative flex flex-col gap-3 border-b border-line py-3 pl-6 pr-4 last:border-0 lg:min-h-[73px] lg:flex-row lg:items-stretch lg:gap-0 lg:py-0 lg:pr-0"
        :class="[selected ? 'bg-[#F3F8F6]' : 'bg-surface', canManage ? 'cursor-pointer hover:bg-[#F3F8F6]' : '']"
        @click="canManage && $emit('select', row)"
    >
        <!-- Strip status stok -->
        <span class="absolute inset-y-0 left-0 w-2" :class="barClass[status]" aria-hidden="true" />

        <!-- Nama + SKU (+ angka pusat di HP) -->
        <div class="flex min-w-0 flex-1 items-center justify-between gap-3 lg:pr-4">
            <ProductImage :src="row.image_url" :name="row.name" :category="row.category" size="sm" class="lg:hidden xl:inline-flex" />
            <div class="min-w-0 flex-1">
                <button
                    v-if="canManage"
                    type="button"
                    class="block max-w-full truncate rounded-sm text-left text-base font-semibold text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                    :aria-pressed="!!selected"
                    :title="row.name"
                    @click.stop="$emit('select', row)"
                >
                    {{ row.name }}
                </button>
                <p v-else class="truncate text-base font-semibold text-ink" :title="row.name">{{ row.name }}</p>
                <p class="text-sm text-ink-muted">{{ row.sku }}</p>
            </div>
            <div class="shrink-0 text-right lg:hidden">
                <span class="block text-xs text-ink-muted">Pusat</span>
                <span class="block text-[25px] font-bold leading-8 tabular-nums" :class="qtyClass[status]">{{ formatNumber(row.quantity) }}</span>
            </div>
        </div>

        <!-- Pusat (desktop) -->
        <div class="hidden w-24 shrink-0 flex-col items-center justify-center border-l border-line lg:flex">
            <span class="text-xs text-ink-muted">Pusat</span>
            <span class="rounded px-1 text-[25px] font-bold leading-8 tabular-nums" :class="[qtyClass[status], { 'motion-safe:animate-flash': flashing }]">
                {{ formatNumber(row.quantity) }}
            </span>
        </div>

        <!-- Tiga jalur toko -->
        <div class="grid grid-cols-3 gap-2 lg:flex lg:gap-0">
            <div
                v-for="lane in lanes"
                :key="lane.marketplace.id"
                class="flex items-center justify-center gap-2 rounded-md border border-line px-2 py-1.5 lg:w-[88px] lg:shrink-0 lg:rounded-none lg:border-0 lg:border-l lg:py-0"
                :class="lane.behind ? 'border-b-[3px] border-b-sasirangan-400 bg-sasirangan-50 lg:border-b-[3px] lg:border-b-sasirangan-400' : ''"
            >
                <span class="inline-flex size-6 items-center justify-center rounded-full text-xs font-semibold text-white" :class="lane.style.bg" :title="lane.marketplace.name" aria-hidden="true">
                    {{ lane.style.initial }}
                </span>
                <span class="sr-only">{{ shortMarketplaceName(lane.marketplace.name) }}:</span>
                <span
                    class="inline-flex items-center gap-1 text-base tabular-nums"
                    :class="[lane.listed ? (lane.behind ? 'font-semibold text-status-menipis-fg' : 'text-ink') : 'text-ink-muted line-through']"
                >
                    {{ lane.qty === null ? '—' : formatNumber(lane.qty) }}
                    <RefreshCw v-if="lane.behind" class="size-3.5 text-status-menipis-fg" aria-hidden="true" />
                    <span v-if="lane.behind" class="sr-only">(tertinggal)</span>
                    <span v-if="!lane.listed" class="sr-only">(tidak tayang)</span>
                </span>
            </div>
        </div>

        <!-- Status sinkron gabungan -->
        <div
            class="flex items-center justify-between gap-3 whitespace-nowrap lg:w-[140px] lg:shrink-0 lg:flex-col lg:items-end lg:justify-center lg:gap-0.5 lg:overflow-hidden lg:border-l lg:border-line lg:px-3"
        >
            <p v-if="behindCount === 0" class="inline-flex items-center gap-1 text-[13px] font-semibold text-status-aman-fg">
                <Check class="size-3.5" aria-hidden="true" /> Selaras
            </p>
            <StatusBadge v-else tone="blue">{{ behindCount }} toko tertinggal</StatusBadge>
            <p class="text-sm text-ink-muted" :title="lastSync ? `Terakhir sinkron ${formatDateTime(lastSync)}` : undefined">
                {{ formatRelative(lastSync, now.getTime()) }}
            </p>
        </div>

        <!-- Aksi per baris -->
        <!-- HP/tablet dan ≥ xl: tombol berteks. lg–xl: ikon saja agar tidak meluber. -->
        <div v-if="canManage" class="flex shrink-0 items-center justify-end gap-2 lg:border-l lg:border-line lg:px-3">
            <Button
                variant="outline"
                size="sm"
                class="lg:size-8 lg:px-0 xl:h-8 xl:w-auto xl:px-3"
                :aria-label="`Sesuaikan stok ${row.name}`"
                title="Sesuaikan stok"
                @click.stop="$emit('adjust', row)"
            >
                <SlidersHorizontal class="hidden lg:block xl:hidden" aria-hidden="true" />
                <span class="lg:hidden xl:inline">Sesuaikan</span>
            </Button>
            <Button
                size="sm"
                class="lg:size-8 lg:px-0 xl:h-8 xl:w-auto xl:px-3"
                :aria-label="`Restok ${row.name}`"
                title="Restok"
                @click.stop="$emit('restock', row)"
            >
                <PackagePlus class="hidden lg:block xl:hidden" aria-hidden="true" />
                <Plus class="lg:hidden xl:block" aria-hidden="true" />
                <span class="lg:hidden xl:inline">Restok</span>
            </Button>
        </div>
    </li>
</template>
