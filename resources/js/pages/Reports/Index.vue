<script setup lang="ts">
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { Button } from '@/components/ui/button';
import { formatNumber, formatRupiah } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { Download, FileSpreadsheet } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    types: Option[];
    filters: { type: string; from: string; to: string };
    headers: string[];
    rows: (string | number)[][];
    total: number;
    previewLimit: number;
    usesDateRange: boolean;
    salesSummary: { revenue: number; orders: number; units: number } | null;
    productSales: { headers: string[]; rows: (string | number)[][] } | null;
}>();

const filter = ref({ ...props.filters });

function selectType(type: string) {
    if (filter.value.type === type) return;
    filter.value.type = type;
    apply();
}

function apply() {
    const query: Record<string, string> = { type: filter.value.type };
    if (filter.value.type !== 'stock') {
        if (filter.value.from) query.from = filter.value.from;
        if (filter.value.to) query.to = filter.value.to;
    }
    router.get(route('reports.index'), query, { preserveState: true, preserveScroll: true, replace: true });
}

const exportUrl = computed(() => route('reports.export', props.usesDateRange ? props.filters : { type: props.filters.type }));
// Laporan Penjualan: tombol utama mengekspor tabel per produk; per hari × toko tetap tersedia
const exportProductUrl = computed(() => route('reports.export', { ...props.filters, group: 'product' }));
const isSales = computed(() => props.filters.type === 'sales' && props.productSales !== null);

// Kolom angka dirata kanan dan diformat id-ID
const isNumberCol = computed(() => props.headers.map((_, i) => props.rows.length > 0 && props.rows.every((r) => typeof r[i] === 'number')));
const cell = (v: string | number) => (typeof v === 'number' ? formatNumber(v) : v || '—');
</script>

<template>
    <Head title="Laporan" />

    <AppLayout :breadcrumbs="[{ title: 'Laporan', href: '/reports' }]">
        <PageHeader title="Laporan">
            <div class="grid w-full gap-3 sm:flex sm:w-auto sm:flex-wrap sm:items-center sm:justify-end">
                <DateRangeFilter v-if="filter.type !== 'stock'" v-model:from="filter.from" v-model:to="filter.to" compact class="sm:w-[24rem]" @change="apply" />
                <Button
                    as="a"
                    :href="isSales ? exportProductUrl : exportUrl"
                    variant="outline"
                    size="header"
                    :class="{ 'pointer-events-none opacity-50': total === 0 }"
                    :aria-disabled="total === 0"
                >
                    <Download aria-hidden="true" /> Ekspor CSV
                </Button>
            </div>
        </PageHeader>

        <div role="tablist" aria-label="Jenis laporan" class="-mt-2 flex gap-1 overflow-x-auto border-b border-line">
            <button
                v-for="t in types"
                :key="t.value"
                type="button"
                role="tab"
                :aria-selected="filter.type === t.value"
                class="-mb-px min-h-11 shrink-0 border-b-2 px-4 text-base focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-focus"
                :class="filter.type === t.value ? 'border-daun-700 font-semibold text-daun-700' : 'border-transparent text-ink-muted hover:text-ink'"
                @click="selectType(t.value)"
            >
                {{ t.label }}
            </button>
        </div>

        <div v-if="salesSummary" class="grid gap-4 sm:grid-cols-3">
            <StatCard label="Total omzet" :value="formatRupiah(salesSummary.revenue)" size="sm" />
            <StatCard label="Pesanan aktif" :value="salesSummary.orders" size="sm" />
            <StatCard label="Total unit terjual" :value="`${formatNumber(salesSummary.units)} pcs`" size="sm" />
        </div>

        <EmptyState v-if="rows.length === 0" :icon="FileSpreadsheet" title="Tidak ada data" description="Tidak ada data untuk jenis laporan dan rentang tanggal ini." />

        <!-- Penjualan: tabel per produk (Figma) + rincian per hari × toko -->
        <template v-else-if="isSales && productSales">
            <div class="overflow-x-auto rounded-lg border border-line bg-surface">
                <table class="w-full text-base">
                    <caption class="sr-only">Penjualan per produk per toko (tanpa pesanan batal)</caption>
                    <thead class="border-b border-line text-left text-[13px] text-ink-muted">
                        <tr>
                            <th v-for="(h, i) in productSales.headers" :key="h" scope="col" class="whitespace-nowrap px-4 py-3 font-semibold" :class="{ 'text-right': i > 0 }">{{ h.replace(' (Rp)', '') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, r) in productSales.rows" :key="r" class="border-b border-line last:border-0">
                            <td
                                v-for="(v, i) in row"
                                :key="i"
                                class="whitespace-nowrap px-4 py-3.5 text-ink"
                                :class="i === 0 ? 'font-semibold' : 'text-right tabular-nums'"
                            >
                                {{ i === row.length - 1 ? formatRupiah(Number(v)) : cell(v) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <details class="rounded-lg border border-line bg-surface">
                <summary class="cursor-pointer px-[25px] py-4 text-[13px] font-semibold text-daun-700">Rincian per hari dan toko ({{ formatNumber(total) }} baris)</summary>
                <div class="overflow-x-auto border-t border-line">
                    <table class="w-full text-base">
                        <caption class="sr-only">Penjualan per hari per toko</caption>
                        <thead class="border-b border-line text-left text-[13px] text-ink-muted">
                            <tr>
                                <th v-for="(h, i) in headers" :key="h" scope="col" class="whitespace-nowrap px-4 py-3 font-semibold" :class="{ 'text-right': isNumberCol[i] }">{{ h }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, r) in rows" :key="r" class="border-b border-line last:border-0">
                                <td v-for="(v, i) in row" :key="i" class="whitespace-nowrap px-4 py-3 text-ink" :class="{ 'text-right tabular-nums': isNumberCol[i] }">{{ cell(v) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="flex flex-wrap items-center gap-x-3 px-[25px] py-3 text-sm text-ink-muted">
                    <span>Pratinjau {{ formatNumber(rows.length) }} dari {{ formatNumber(total) }} baris.</span>
                    <a :href="exportUrl" class="font-semibold text-daun-700 hover:underline">Unduh CSV per hari dan toko</a>
                </p>
            </details>
        </template>

        <div v-else>
            <div class="overflow-x-auto rounded-lg border border-line bg-surface">
                <table class="w-full text-base">
                    <caption class="sr-only">Pratinjau laporan</caption>
                    <thead class="border-b border-line text-left text-[13px] text-ink-muted">
                        <tr>
                            <th v-for="(h, i) in headers" :key="h" scope="col" class="whitespace-nowrap px-4 py-3 font-semibold" :class="{ 'text-right': isNumberCol[i] }">{{ h }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, r) in rows" :key="r" class="border-b border-line last:border-0">
                            <td
                                v-for="(v, i) in row"
                                :key="i"
                                class="whitespace-nowrap px-4 py-3.5 text-ink"
                                :class="{ 'text-right tabular-nums': isNumberCol[i], 'font-semibold': i === 0 && !isNumberCol[i] }"
                            >
                                {{ cell(v) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-sm text-ink-muted">
                Pratinjau {{ formatNumber(rows.length) }} dari {{ formatNumber(total) }} baris.
                <template v-if="total > previewLimit">Semua baris ada di file CSV.</template>
            </p>
        </div>
    </AppLayout>
</template>
