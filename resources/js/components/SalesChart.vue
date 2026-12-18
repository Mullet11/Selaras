<script setup lang="ts">
import { formatRupiah, formatShortDate } from '@/composables/useFormat';
import { shortMarketplaceName } from '@/composables/useMarketplace';
import { BarElement, CategoryScale, Chart as ChartJS, LinearScale, Tooltip, type ChartData, type ChartOptions } from 'chart.js';
import { useMediaQuery } from '@vueuse/core';
import { computed, ref } from 'vue';
import { Bar } from 'vue-chartjs';

ChartJS.register(BarElement, CategoryScale, LinearScale, Tooltip);

/**
 * Panel grafik bar bertumpuk penjualan 7 hari per toko (Figma Dasbor).
 * Header: judul + legenda + pilihan Grafik/Tabel. Bar: lebar maks 56px, sudut atas 6px, bawah→atas S, T, K.
 * Aksesibilitas: canvas diberi ringkasan aria-label, dan datanya tersedia sebagai tabel.
 */
const props = defineProps<{
    title: string;
    days: string[];
    series: { code: string; name: string; data: number[] }[];
}>();

// Warna jalur marketplace = token mp.* di tailwind.config.js
const colors: Record<string, string> = { shopee: '#7A4FD6', tokopedia: '#0F7C8C', tiktok: '#B0466B' };
const initials: Record<string, string> = { shopee: 'S', tokopedia: 'T', tiktok: 'K' };
const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)');
const showTable = ref(false);

const totals = computed(() => props.days.map((_, i) => props.series.reduce((sum, s) => sum + (s.data[i] ?? 0), 0)));
const grandTotal = computed(() => totals.value.reduce((a, b) => a + b, 0));
const isEmpty = computed(() => grandTotal.value === 0);
const lastIndex = computed(() => props.days.length - 1);

const chartData = computed<ChartData<'bar'>>(() => ({
    labels: props.days.map(formatShortDate),
    datasets: props.series.map((s, i) => ({
        label: shortMarketplaceName(s.name),
        data: s.data,
        backgroundColor: colors[s.code] ?? '#55606F',
        // Hanya segmen paling atas yang membulat
        borderRadius: i === props.series.length - 1 ? { topLeft: 6, topRight: 6, bottomLeft: 0, bottomRight: 0 } : 0,
        borderSkipped: false,
        maxBarThickness: 56,
    })),
}));

const options = computed<ChartOptions<'bar'>>(() => ({
    responsive: true,
    maintainAspectRatio: false,
    animation: reducedMotion.value ? false : { duration: 200 },
    plugins: {
        legend: { display: false },
        tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${formatRupiah(Number(ctx.raw))}` } },
    },
    scales: {
        x: {
            stacked: true,
            grid: { display: false },
            border: { display: true, color: '#D3D9E0' },
            ticks: {
                color: (ctx) => (ctx.index === lastIndex.value ? '#16202E' : '#55606F'),
                font: (ctx) => ({ family: 'Plus Jakarta Sans', size: 14, weight: ctx.index === lastIndex.value ? 600 : 400 }),
            },
        },
        y: { stacked: true, display: false, grid: { display: false } },
    },
}));

const ariaLabel = computed(
    () =>
        `Grafik penjualan 7 hari per toko, total ${formatRupiah(grandTotal.value)}. ` +
        props.days.map((d, i) => `${formatShortDate(d)}: ${formatRupiah(totals.value[i])}`).join('; ') +
        '.',
);

const segBase = 'px-3 py-1 text-[13px] font-semibold leading-[18px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-focus';
</script>

<template>
    <section class="rounded-lg border border-line bg-surface p-[25px]" aria-labelledby="grafik">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <h2 id="grafik" class="text-lg font-bold leading-[26px] text-ink">{{ title }}</h2>
            <div class="flex flex-wrap items-center gap-6">
                <ul class="flex flex-wrap items-center gap-4" aria-label="Keterangan warna">
                    <li v-for="s in series" :key="s.code" class="flex items-center gap-2 text-sm text-ink">
                        <span class="size-3 rounded-md" :style="{ backgroundColor: colors[s.code] ?? '#55606F' }" aria-hidden="true" />
                        {{ shortMarketplaceName(s.name) }} ({{ initials[s.code] ?? s.code.charAt(0).toUpperCase() }})
                    </li>
                </ul>
                <div v-if="!isEmpty" class="inline-flex overflow-hidden rounded-md border border-line" role="group" aria-label="Tampilan data">
                    <button type="button" :class="[segBase, !showTable ? 'bg-daun-700 text-white' : 'bg-surface text-ink-muted hover:text-ink']" :aria-pressed="!showTable" @click="showTable = false">
                        Grafik
                    </button>
                    <button type="button" :class="[segBase, showTable ? 'bg-daun-700 text-white' : 'bg-surface text-ink-muted hover:text-ink']" :aria-pressed="showTable" @click="showTable = true">
                        Tabel
                    </button>
                </div>
            </div>
        </div>

        <p v-if="isEmpty" class="flex h-[224px] items-center justify-center rounded-md bg-canvas text-sm text-ink-muted">Belum ada penjualan dalam 7 hari terakhir.</p>
        <template v-else>
            <div v-show="!showTable" class="relative h-[256px]">
                <Bar :data="chartData" :options="options" role="img" :aria-label="ariaLabel" />
            </div>
            <div v-if="showTable" class="overflow-x-auto">
                <table class="w-full text-base">
                    <caption class="sr-only">Penjualan 7 hari per toko (Rp)</caption>
                    <thead class="border-b border-line text-left">
                        <tr>
                            <th scope="col" class="py-3 pr-4 text-[13px] font-semibold text-ink-muted">Tanggal</th>
                            <th v-for="s in series" :key="s.code" scope="col" class="py-3 pr-4 text-right text-[13px] font-semibold text-ink-muted">
                                {{ shortMarketplaceName(s.name) }}
                            </th>
                            <th scope="col" class="py-3 text-right text-[13px] font-semibold text-ink-muted">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(d, i) in days" :key="d" class="border-b border-line last:border-0">
                            <th scope="row" class="py-2.5 pr-4 text-left font-normal">{{ formatShortDate(d) }}</th>
                            <td v-for="s in series" :key="s.code" class="py-2.5 pr-4 text-right tabular-nums">{{ formatRupiah(s.data[i] ?? 0) }}</td>
                            <td class="py-2.5 text-right font-semibold tabular-nums">{{ formatRupiah(totals[i]) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </section>
</template>
