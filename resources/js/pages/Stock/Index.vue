<script setup lang="ts">
import AdjustStockModal from '@/components/AdjustStockModal.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import RestockModal from '@/components/RestockModal.vue';
import SearchInput from '@/components/SearchInput.vue';
import SyncLane from '@/components/SyncLane.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, Paginated, SharedData, StockRow } from '@/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { Plus } from 'lucide-vue-next';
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
    { value: 'aman', label: 'Aman' },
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

// Baris terpilih (klik baris) dipakai tombol Penyesuaian / Restok di header.
// Ambil data terbaru dari props agar angka di modal tidak basi setelah halaman dimuat ulang.
const selectedId = ref<number | null>(null);
const selected = computed<StockRow | null>(() => props.rows.data.find((r) => r.id === selectedId.value) ?? null);
const restockOpen = ref(false);
const adjustOpen = ref(false);

function select(row: StockRow) {
    selectedId.value = selectedId.value === row.id ? null : row.id;
}
function openRestock(row: StockRow) {
    selectedId.value = row.id;
    restockOpen.value = true;
}
function openAdjust(row: StockRow) {
    selectedId.value = row.id;
    adjustOpen.value = true;
}
</script>

<template>
    <Head title="Stok Pusat" />

    <AppLayout :breadcrumbs="[{ title: 'Stok Pusat', href: '/stock' }]">
        <PageHeader title="Stok Pusat" subtitle="Jalur sinkronisasi stok gudang ke Shopee, Tokopedia, dan TikTok Shop">
            <template v-if="canManage">
                <span v-if="!selected" class="hidden text-sm text-ink-muted xl:inline">Pilih produk di tabel</span>
                <span v-else class="max-w-[16rem] truncate text-sm font-semibold text-ink" aria-live="polite">{{ selected.name }}</span>
                <Button variant="outline" size="header" :disabled="!selected" @click="adjustOpen = true">Penyesuaian</Button>
                <Button size="header" :disabled="!selected" @click="restockOpen = true"><Plus aria-hidden="true" /> Restok</Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 rounded-lg border border-line bg-surface p-4 lg:flex-row lg:items-center lg:justify-between">
            <SearchInput id="stock-q" v-model="q" label="Cari produk" placeholder="Cari produk atau SKU…" class="lg:w-[300px] lg:shrink-0 xl:w-[344px]" @input="debouncedSearch" />
            <!-- HP: chip digeser ke samping. Desktop: chip turun baris bila sempit, tidak pernah meluber. -->
            <div class="-mx-4 flex min-w-0 gap-2 overflow-x-auto px-4 lg:mx-0 lg:flex-wrap lg:justify-end lg:overflow-visible lg:px-0" role="group" aria-label="Filter status stok">
                <button
                    v-for="chip in chips"
                    :key="chip.value"
                    type="button"
                    class="min-h-9 shrink-0 rounded-full px-3 text-[13px] font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                    :class="filters.status === chip.value ? 'bg-daun-700 text-white' : 'bg-canvas text-ink hover:bg-daun-50'"
                    :aria-pressed="filters.status === chip.value"
                    @click="applyFilters(chip.value)"
                >
                    {{ chip.label }}
                </button>
            </div>
        </div>

        <EmptyState v-if="rows.data.length === 0" title="Tidak ada produk yang cocok" description="Coba hapus pencarian atau pilih filter Semua.">
            <Button variant="outline" @click="(q = ''), applyFilters('')">Hapus filter</Button>
        </EmptyState>

        <div v-else>
            <ul class="overflow-hidden rounded-lg border border-line bg-surface" aria-label="Jalur sinkron stok per produk">
                <SyncLane
                    v-for="row in rows.data"
                    :key="row.id"
                    :row="row"
                    :marketplaces="marketplaces"
                    :can-manage="canManage"
                    :selected="row.id === selectedId"
                    @select="select"
                    @restock="openRestock"
                    @adjust="openAdjust"
                />
            </ul>
            <Pagination :links="rows.meta.links" />
        </div>

        <RestockModal v-model:open="restockOpen" :row="selected" />
        <AdjustStockModal v-model:open="adjustOpen" :row="selected" :reasons="adjustReasons" />
    </AppLayout>
</template>
