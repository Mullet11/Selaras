<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import StockBadge from '@/components/StockBadge.vue';
import { Button } from '@/components/ui/button';
import { formatNumber, formatRelative } from '@/composables/useFormat';
import { marketplaceStyle } from '@/composables/useMarketplace';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, usePoll } from '@inertiajs/vue3';
import { useDocumentVisibility, useNow } from '@vueuse/core';
import { CircleCheck, Pause, Play, RefreshCw, WifiOff } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

type StoreSummary = { id: number; code: string; name: string; listed_count: number; out_of_sync: number; last_synced_at: string | null };
type StoreListing = {
    id: number;
    marketplace_id: number;
    product_id: number;
    name: string;
    sku: string;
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
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-ink">Marketplace</h1>
                <p class="text-sm text-ink-muted">
                    Tampilan stok di tiga toko simulasi.
                    <span v-if="paused">Pembaruan otomatis dijeda.</span>
                    <span v-else>Diperbarui otomatis tiap 5 detik · terakhir {{ formatRelative(new Date(lastRefresh).toISOString(), now.getTime()) }}.</span>
                </p>
            </div>
            <Button variant="outline" :aria-pressed="paused" @click="togglePause">
                <Play v-if="paused" aria-hidden="true" />
                <Pause v-else aria-hidden="true" />
                {{ paused ? 'Lanjutkan' : 'Jeda' }}
            </Button>
        </div>

        <p v-if="connectionLost" class="mb-4 flex items-center gap-2 rounded-md border border-status-habis-bar bg-status-habis-bg px-3 py-2 text-sm text-status-habis-fg" role="alert">
            <WifiOff class="size-4" aria-hidden="true" /> Koneksi terputus. Angka di bawah mungkin bukan yang terbaru; mencoba lagi otomatis.
        </p>

        <!-- Kartu ringkasan per toko -->
        <div class="mb-6 grid gap-3 md:grid-cols-3">
            <article v-for="m in marketplaces" :key="m.id" class="rounded-lg border border-line bg-surface p-4">
                <header class="mb-3 flex items-center gap-2">
                    <span class="inline-flex size-8 items-center justify-center rounded-md font-bold text-white" :class="marketplaceStyle(m.code).bg" aria-hidden="true">
                        {{ marketplaceStyle(m.code).initial }}
                    </span>
                    <h2 class="font-semibold text-ink">{{ m.name }}</h2>
                </header>
                <dl class="grid grid-cols-2 gap-1 text-sm">
                    <dt class="text-ink-muted">Produk tayang</dt>
                    <dd class="text-right font-semibold tabular-nums">{{ formatNumber(m.listed_count) }}</dd>
                    <dt class="text-ink-muted">Status</dt>
                    <dd class="text-right">
                        <span v-if="m.out_of_sync === 0" class="inline-flex items-center gap-1 font-semibold text-status-aman-fg">
                            <CircleCheck class="size-4" aria-hidden="true" /> Selaras
                        </span>
                        <span v-else class="inline-flex items-center gap-1 font-semibold text-status-sinkron-fg">
                            <RefreshCw class="size-4" aria-hidden="true" /> {{ m.out_of_sync }} tertinggal
                        </span>
                    </dd>
                    <dt class="text-ink-muted">Sinkron terakhir</dt>
                    <dd class="text-right">{{ formatRelative(m.last_synced_at, now.getTime()) }}</dd>
                </dl>
            </article>
        </div>

        <!-- Tab per toko -->
        <div role="tablist" aria-label="Pilih toko" class="mb-3 flex gap-1 overflow-x-auto border-b border-line">
            <button
                v-for="m in marketplaces"
                :id="`tab-${m.id}`"
                :key="m.id"
                type="button"
                role="tab"
                :aria-selected="activeId === m.id"
                :aria-controls="`panel-${m.id}`"
                :tabindex="activeId === m.id ? 0 : -1"
                class="-mb-px min-h-11 shrink-0 border-b-2 px-4 text-sm font-semibold"
                :class="activeId === m.id ? 'border-daun-700 text-daun-800' : 'border-transparent text-ink-muted hover:text-ink'"
                @click="activeId = m.id"
            >
                {{ m.name }}
            </button>
        </div>

        <div v-if="activeId !== null" :id="`panel-${activeId}`" role="tabpanel" :aria-labelledby="`tab-${activeId}`">
            <EmptyState v-if="activeListings.length === 0" title="Belum ada produk tayang" description="Centang toko ini di form produk agar produk tampil di sini." />

            <div v-else class="overflow-x-auto rounded-lg border border-line bg-surface">
                <table class="w-full text-sm">
                    <caption class="sr-only">Stok produk di toko terpilih dibanding stok pusat</caption>
                    <thead class="bg-canvas text-left text-ink-muted">
                        <tr>
                            <th scope="col" class="px-3 py-2 font-semibold">Produk</th>
                            <th scope="col" class="px-3 py-2 text-right font-semibold">Stok di toko</th>
                            <th scope="col" class="hidden px-3 py-2 text-right font-semibold sm:table-cell">Pusat</th>
                            <th scope="col" class="hidden px-3 py-2 font-semibold md:table-cell">Status</th>
                            <th scope="col" class="hidden px-3 py-2 font-semibold lg:table-cell">Sinkron</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="l in activeListings"
                            :key="l.id"
                            class="border-t border-line"
                            :class="l.synced_qty !== l.central_qty ? 'bg-sasirangan-50' : ''"
                        >
                            <td class="px-3 py-2">
                                <p class="font-semibold text-ink">{{ l.name }}</p>
                                <p class="text-xs text-ink-muted">{{ l.sku }}</p>
                            </td>
                            <td class="px-3 py-2 text-right">
                                <span class="inline-flex items-center gap-1 rounded px-1 font-semibold tabular-nums" :class="{ 'motion-safe:animate-flash': changedIds.has(l.id) }">
                                    {{ formatNumber(l.synced_qty) }}
                                    <RefreshCw v-if="l.synced_qty !== l.central_qty" class="size-3.5 text-status-menipis-fg" aria-label="tertinggal dari pusat" />
                                </span>
                            </td>
                            <td class="hidden px-3 py-2 text-right tabular-nums text-ink-muted sm:table-cell">{{ formatNumber(l.central_qty) }}</td>
                            <td class="hidden px-3 py-2 md:table-cell"><StockBadge :quantity="l.synced_qty" :min-stock="l.min_stock" /></td>
                            <td class="hidden px-3 py-2 text-ink-muted lg:table-cell">{{ formatRelative(l.synced_at, now.getTime()) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <p class="sr-only" aria-live="polite" aria-atomic="true">{{ announcement }}</p>
    </AppLayout>
</template>
