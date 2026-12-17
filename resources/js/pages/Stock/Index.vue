<script setup lang="ts">
import AdjustStockModal from '@/components/AdjustStockModal.vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import RestockModal from '@/components/RestockModal.vue';
import SyncLane from '@/components/SyncLane.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, Paginated, SharedData, StockRow } from '@/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref } from 'vue';

const props = defineProps<{
    rows: Paginated<StockRow>;
    marketplaces: MarketplaceOption[];
    filters: { q: string; status: string };
    adjustReasons: string[];
}>();

const page = usePage<SharedData>();
const canManage = computed(() => !!page.props.auth.can?.manageStock);

const q = ref(props.filters.q);

const chips = [
    { value: '', label: 'Semua' },
    { value: 'menipis', label: 'Menipis' },
    { value: 'habis', label: 'Habis' },
    { value: 'belum-sinkron', label: 'Belum sinkron' },
];

function applyFilters(status = props.filters.status) {
    router.get(
        route('stock.index'),
        { q: q.value || undefined, status: status || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
const debouncedSearch = useDebounceFn(() => applyFilters(), 350);

// Modal yang sedang dibuka dan baris yang dipilih
const selected = ref<StockRow | null>(null);
const restockOpen = ref(false);
const adjustOpen = ref(false);

function openRestock(row: StockRow) {
    selected.value = row;
    restockOpen.value = true;
}
function openAdjust(row: StockRow) {
    selected.value = row;
    adjustOpen.value = true;
}
</script>

<template>
    <Head title="Stok Pusat" />

    <AppLayout :breadcrumbs="[{ title: 'Stok Pusat', href: '/stock' }]">
        <h1 class="text-xl font-bold text-ink">Stok Pusat</h1>
        <p class="mb-4 text-sm text-ink-muted">Satu angka stok untuk semua toko. Setiap perubahan langsung disalin ke ketiga toko simulasi.</p>

        <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 lg:mx-0 lg:px-0" role="group" aria-label="Filter status stok">
                <button
                    v-for="chip in chips"
                    :key="chip.value"
                    type="button"
                    class="min-h-10 shrink-0 rounded-full border px-4 text-sm font-semibold transition-colors"
                    :class="filters.status === chip.value ? 'border-daun-700 bg-daun-700 text-white' : 'border-line-strong bg-surface text-ink hover:bg-daun-50'"
                    :aria-pressed="filters.status === chip.value"
                    @click="applyFilters(chip.value)"
                >
                    {{ chip.label }}
                </button>
            </div>
            <div class="lg:w-72">
                <label for="stock-q" class="sr-only">Cari produk</label>
                <Input id="stock-q" v-model="q" type="search" placeholder="Cari nama atau SKU…" class="h-10 bg-surface" @input="debouncedSearch" />
            </div>
        </div>

        <EmptyState
            v-if="rows.data.length === 0"
            title="Tidak ada produk yang cocok"
            description="Coba hapus pencarian atau pilih filter Semua."
        >
            <Button variant="outline" @click="(q = ''), applyFilters('')">Hapus filter</Button>
        </EmptyState>

        <template v-else>
            <ul class="overflow-hidden rounded-lg border border-line" aria-label="Jalur sinkron stok per produk">
                <SyncLane
                    v-for="row in rows.data"
                    :key="row.id"
                    :row="row"
                    :marketplaces="marketplaces"
                    :can-manage="canManage"
                    @restock="openRestock"
                    @adjust="openAdjust"
                />
            </ul>
            <Pagination :links="rows.meta.links" />
        </template>

        <RestockModal v-model:open="restockOpen" :row="selected" />
        <AdjustStockModal v-model:open="adjustOpen" :row="selected" :reasons="adjustReasons" />
    </AppLayout>
</template>
