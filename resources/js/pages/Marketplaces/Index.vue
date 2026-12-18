<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import ProductImage from '@/components/ProductImage.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatNumber, formatRelative, formatRupiah } from '@/composables/useFormat';
import { marketplaceStyle, shortMarketplaceName } from '@/composables/useMarketplace';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, usePoll } from '@inertiajs/vue3';
import { useDocumentVisibility, useNow } from '@vueuse/core';
import { Pause, Play, RefreshCw, WifiOff } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

type StoreSummary = { id: number; code: string; name: string; listed_count: number; out_of_sync: number; last_synced_at: string | null };
type StoreListing = {
    id: number;
    marketplace_id: number;
    product_id: number;
    name: string;
    sku: string;
    category: string;
    image_url: string | null;
    price: number;
    min_stock: number;
    central_qty: number;
    synced_qty: number;
    synced_at: string | null;
};

const props = defineProps<{ marketplaces: StoreSummary[]; listings: StoreListing[] }>();

const POLL_MS = 5000;
const now = useNow({ interval: 1000 });

const activeId = ref<number | null>(props.marketplaces[0]?.id ?? null);
const activeListings = computed(() => props.listings.filter((l) => l.marketplace_id === activeId.value));
const activeStore = computed(() => props.marketplaces.find((m) => m.id === activeId.value) ?? null);

// ── Polling: hanya prop marketplaces + listings, berhenti saat tab tersembunyi atau dijeda ──
const paused = ref(false);
const connectionLost = ref(false);
const lastRefresh = ref(Date.now());
let pollOk = true;

const { start, stop } = usePoll(
    POLL_MS,
    {
        only: ['marketplaces', 'listings'],
        onStart: () => (pollOk = false),
        onSuccess: () => {
            pollOk = true;
            connectionLost.value = false;
            lastRefresh.value = Date.now();
        },
        // Selesai tanpa sukses (jaringan putus / server error) → tampilkan banner
        onFinish: (visit) => {
            if (!pollOk && !visit.cancelled && !visit.interrupted) connectionLost.value = true;
        },
    },
    { autoStart: true, keepAlive: true },
);

const visibility = useDocumentVisibility();
watch([visibility, paused], ([v, p]) => {
    if (v === 'visible' && !p) {
        router.reload({ only: ['marketplaces', 'listings'] }); // langsung segarkan saat kembali ke tab
        start();
    } else {
        stop();
    }
});
onBeforeUnmount(stop);

function togglePause() {
    paused.value = !paused.value;
}

// ── aria-live: umumkan hanya angka yang berubah ──
const announcement = ref('');
watch(
    () => props.listings,
    (next, prev) => {
        if (!prev) return;
        const before = new Map(prev.map((l) => [l.id, l.synced_qty]));
        const storeName = new Map(props.marketplaces.map((m) => [m.id, m.name]));
        const changes = next
            .filter((l) => before.has(l.id) && before.get(l.id) !== l.synced_qty)
            .map((l) => `${l.name} di ${storeName.get(l.marketplace_id) ?? 'toko'} sekarang ${l.synced_qty}`);
        if (changes.length === 0) return;
        announcement.value = changes.length > 3 ? `${changes.length} stok berubah. ${changes.slice(0, 3).join('. ')}.` : `${changes.join('. ')}.`;
        changedIds.value = new Set(next.filter((l) => before.get(l.id) !== l.synced_qty).map((l) => l.id));
        setTimeout(() => (changedIds.value = new Set()), 650);
    },
);
const changedIds = ref<Set<number>>(new Set());
</script>

<template>
    <Head title="Marketplace" />

    <AppLayout :breadcrumbs="[{ title: 'Marketplace', href: '/marketplaces' }]">
        <PageHeader title="Marketplace">
            <div class="flex h-[42px] items-center gap-3 rounded-md border border-line bg-surface pl-3 pr-1 text-sm text-ink-muted">
                <span v-if="paused">Pembaruan otomatis dijeda</span>
                <span v-else :title="`Terakhir ${formatRelative(new Date(lastRefresh).toISOString(), now.getTime())}`">Diperbarui otomatis tiap 5 dtk</span>
                <button
                    type="button"
                    class="inline-flex size-8 items-center justify-center rounded-md text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                    :aria-pressed="paused"
                    :aria-label="paused ? 'Lanjutkan pembaruan otomatis' : 'Jeda pembaruan otomatis'"
                    @click="togglePause"
                >
                    <Play v-if="paused" class="size-4" aria-hidden="true" />
                    <Pause v-else class="size-4" aria-hidden="true" />
                </button>
            </div>
        </PageHeader>

        <p v-if="connectionLost" class="flex items-center gap-2 rounded-md border border-[#F3B7B2] bg-status-habis-bg px-3 py-2.5 text-sm text-status-habis-fg" role="alert">
            <WifiOff class="size-4" aria-hidden="true" /> Koneksi terputus. Angka di bawah mungkin bukan yang terbaru; mencoba lagi otomatis.
        </p>

        <!-- Kartu ringkasan per toko -->
        <div class="grid gap-4 md:grid-cols-3">
            <article v-for="m in marketplaces" :key="m.id" class="rounded-lg border border-line bg-surface p-[25px]">
                <header class="flex items-center justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="inline-flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white" :class="marketplaceStyle(m.code).bg" aria-hidden="true">
                            {{ marketplaceStyle(m.code).initial }}
                        </span>
                        <h2 class="truncate text-lg font-bold leading-[26px] text-ink">{{ shortMarketplaceName(m.name) }}</h2>
                    </div>
                    <StatusBadge>Simulasi</StatusBadge>
                </header>
                <p class="mt-3 flex items-baseline gap-1">
                    <span class="text-[39px] font-bold leading-[44px] tracking-[-0.5px] tabular-nums text-ink">{{ formatNumber(m.listed_count) }}</span>
                    <span class="text-base text-ink-muted">produk</span>
                </p>
                <div class="mt-3 flex items-center justify-between gap-2 border-t border-line pt-3">
                    <StatusBadge v-if="m.out_of_sync === 0" tone="green">Tersinkron</StatusBadge>
                    <StatusBadge v-else tone="blue"><RefreshCw class="size-3" aria-hidden="true" /> {{ m.out_of_sync }} tertinggal</StatusBadge>
                    <span class="text-sm text-ink-muted">{{ formatRelative(m.last_synced_at, now.getTime()) }}</span>
                </div>
            </article>
        </div>

        <!-- Tab per toko + tabel -->
        <section class="overflow-hidden rounded-lg border border-line bg-surface">
            <div role="tablist" aria-label="Pilih toko" class="flex gap-1 overflow-x-auto border-b border-line px-4 pt-2">
                <button
                    v-for="m in marketplaces"
                    :id="`tab-${m.id}`"
                    :key="m.id"
                    type="button"
                    role="tab"
                    :aria-selected="activeId === m.id"
                    :aria-controls="`panel-${m.id}`"
                    :tabindex="activeId === m.id ? 0 : -1"
                    class="-mb-px min-h-11 shrink-0 border-b-2 px-4 text-base focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-focus"
                    :class="activeId === m.id ? 'border-daun-700 font-semibold text-daun-700' : 'border-transparent text-ink-muted hover:text-ink'"
                    @click="activeId = m.id"
                >
                    {{ shortMarketplaceName(m.name) }}
                </button>
            </div>

            <div v-if="activeId !== null" :id="`panel-${activeId}`" role="tabpanel" :aria-labelledby="`tab-${activeId}`">
                <div v-if="activeListings.length === 0" class="p-6">
                    <EmptyState title="Belum ada produk tayang" description="Centang toko ini di form produk agar produk tampil di sini." />
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-base">
                        <caption class="sr-only">Stok produk di toko terpilih dibanding stok pusat</caption>
                        <thead class="border-b border-line text-left text-[13px] text-ink-muted">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">SKU</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Nama produk</th>
                                <th scope="col" class="hidden px-4 py-3 text-right font-semibold md:table-cell">Harga di toko</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Stok di {{ activeStore ? shortMarketplaceName(activeStore.name) : 'toko' }}</th>
                                <th scope="col" class="hidden px-4 py-3 text-right font-semibold sm:table-cell">Stok pusat</th>
                                <th scope="col" class="hidden px-4 py-3 text-right font-semibold lg:table-cell">Sinkron</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="l in activeListings"
                                :key="l.id"
                                class="border-b border-line last:border-0"
                                :class="l.synced_qty !== l.central_qty ? 'bg-sasirangan-50' : ''"
                            >
                                <td class="whitespace-nowrap px-4 py-3.5 text-ink-muted">{{ l.sku }}</td>
                                <td class="px-4 py-3.5 font-semibold text-ink">
                                    <span class="flex items-center gap-3">
                                        <ProductImage :src="l.image_url" :name="l.name" :category="l.category" size="sm" />
                                        <span class="min-w-0">{{ l.name }}</span>
                                    </span>
                                </td>
                                <td class="hidden whitespace-nowrap px-4 py-3.5 text-right tabular-nums md:table-cell">{{ formatRupiah(l.price) }}</td>
                                <td class="px-4 py-3.5 text-right">
                                    <span class="inline-flex items-center gap-1 rounded px-1 tabular-nums" :class="{ 'motion-safe:animate-flash': changedIds.has(l.id) }">
                                        {{ formatNumber(l.synced_qty) }}
                                        <RefreshCw v-if="l.synced_qty !== l.central_qty" class="size-3.5 text-status-menipis-fg" aria-label="tertinggal dari pusat" />
                                    </span>
                                </td>
                                <td class="hidden px-4 py-3.5 text-right tabular-nums sm:table-cell">{{ formatNumber(l.central_qty) }}</td>
                                <td class="hidden whitespace-nowrap px-4 py-3.5 text-right text-sm text-ink-muted lg:table-cell">{{ formatRelative(l.synced_at, now.getTime()) }}</td>
                                <td class="px-4 py-3.5 text-right">
                                    <StatusBadge v-if="l.synced_qty === l.central_qty" tone="green">Tersinkron</StatusBadge>
                                    <StatusBadge v-else tone="blue">Belum sinkron</StatusBadge>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <p class="sr-only" aria-live="polite" aria-atomic="true">{{ announcement }}</p>
    </AppLayout>
</template>
