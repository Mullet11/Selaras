<script setup lang="ts">
import ConfirmButton from '@/components/ConfirmButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import ProductImage from '@/components/ProductImage.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatNumber, formatRelative, formatRupiah } from '@/composables/useFormat';
import { syncStatusView as statusView } from '@/composables/useSyncStatus';
import AppLayout from '@/layouts/AppLayout.vue';
import type { SyncStatus } from '@/types';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { useNow } from '@vueuse/core';
import { LoaderCircle, PackageSearch, RefreshCw, TriangleAlert } from 'lucide-vue-next';
import { computed, ref } from 'vue';

/**
 * Status integrasi Shopify. Halaman ini hanya menampilkan isi database (dipolling tiap 5 detik).
 * "Terbaca di Shopify" adalah angka hasil baca API, dengan waktu bacanya, bukan salinan stok pusat.
 */
type Connection = {
    shop_name: string;
    shop_domain: string;
    location_name: string;
    api_version: string;
    last_success_at: string | null;
    last_error: string | null;
    monitor_alive: boolean;
};
type LinkedProduct = {
    id: number;
    sku: string;
    name: string;
    category: string;
    image_url: string | null;
    central_qty: number;
    shopify_qty: number;
    read_at: string | null;
    verified_at: string | null;
    status: SyncStatus;
    message: string | null;
    details_pending: boolean;
};
type ExportStatus = { missing: number; queued: number; errors: { sku: string; name: string; message: string }[] };
type LogRow = {
    id: number;
    created_at: string;
    level: 'info' | 'success' | 'warning' | 'error';
    message: string;
    actor: string;
    order_id: number | null;
    order_code: string | null;
    request_id: string | null;
};
type CatalogItem = {
    variant_id: string;
    sku: string;
    title: string;
    price: number;
    available: number | null;
    local_name: string | null;
    local_qty: number | null;
};

const props = defineProps<{
    configured: boolean;
    connection: Connection | null;
    listings: LinkedProduct[];
    logs: LogRow[] | null;
    export: ExportStatus | null;
    catalog?: { error: string | null; items: CatalogItem[] } | null;
    can: { manage: boolean; sync: boolean };
}>();

const now = useNow({ interval: 1000 });
usePoll(5000, { only: ['connection', 'listings', 'logs', 'export'] });

const dotClass = { info: 'bg-line-strong', success: 'bg-status-aman-bar', warning: 'bg-status-menipis-bar', error: 'bg-status-habis-bar' };

// Daftar panjang diringkas; server sudah menaruh yang butuh perhatian dan yang terbaru di atas
const SHORT_LIST = 8;
const showAll = ref(false);
const visibleListings = computed(() => (showAll.value ? props.listings : props.listings.slice(0, SHORT_LIST)));

const conflicts = computed(() => props.listings.filter((l) => l.status === 'conflict'));
const clock = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: 'Asia/Makassar' });

// Satu aksi pada satu waktu; `busy` berisi nama aksi yang sedang berjalan
const busy = ref<string | null>(null);
function send(key: string, method: 'post' | 'delete', url: string, data: Record<string, string> = {}, done?: () => void) {
    busy.value = key;
    router.visit(url, {
        method,
        data,
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            busy.value = null;
            done?.();
        },
    });
}
function loadCatalog() {
    busy.value = 'catalog';
    router.reload({ only: ['catalog'], onFinish: () => (busy.value = null) });
}
function link(variantId: string) {
    send(variantId, 'post', route('shopify.link'), { variant_id: variantId }, loadCatalog);
}
</script>

<template>
    <Head title="Integrasi Shopify" />

    <AppLayout :breadcrumbs="[{ title: 'Integrasi Shopify', href: '/integrations/shopify' }]">
        <PageHeader title="Integrasi Shopify">
            <Button v-if="connection && can.sync" size="header" :disabled="busy !== null" @click="send('run', 'post', route('shopify.run'))">
                <LoaderCircle v-if="busy === 'run'" class="animate-spin" aria-hidden="true" />
                <RefreshCw v-else aria-hidden="true" />
                {{ busy === 'run' ? 'Menarik data…' : 'Tarik sekarang' }}
            </Button>
        </PageHeader>

        <EmptyState
            v-if="!connection"
            title="Toko Shopify belum terhubung"
            :description="configured ? 'Kredensial sudah ada di server. Owner bisa memeriksa akses dan menghubungkan toko.' : 'Isi SHOPIFY_SHOP_DOMAIN, SHOPIFY_CLIENT_ID, dan SHOPIFY_CLIENT_SECRET di file .env server.'"
        >
            <Button v-if="configured && can.manage" :disabled="busy !== null" @click="send('connect', 'post', route('shopify.connect'))">
                <LoaderCircle v-if="busy === 'connect'" class="animate-spin" aria-hidden="true" /> Hubungkan toko
            </Button>
        </EmptyState>

        <template v-else>
            <p v-if="connection.last_error" class="flex items-start gap-2 rounded-md border border-[#F3B7B2] bg-status-habis-bg px-3 py-2.5 text-sm text-status-habis-fg" role="alert">
                <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <span>{{ connection.last_error }} Angka Shopify di bawah adalah hasil baca terakhir yang berhasil.</span>
            </p>

            <section class="flex flex-col gap-4 rounded-lg border border-line bg-surface p-[25px] md:flex-row md:items-center md:justify-between" aria-labelledby="toko">
                <div class="min-w-0">
                    <h2 id="toko" class="text-lg font-bold leading-[26px] text-ink">{{ connection.shop_name }}</h2>
                    <p class="break-all text-sm text-ink-muted">{{ connection.shop_domain }}</p>
                    <p class="text-sm text-ink-muted">Lokasi stok: {{ connection.location_name }} · Admin API {{ connection.api_version }}</p>
                </div>
                <div class="flex flex-col items-start gap-1.5 md:items-end">
                    <StatusBadge :tone="connection.monitor_alive ? 'green' : 'yellow'">{{ connection.monitor_alive ? 'Pemantau aktif' : 'Pemantau tidak berjalan' }}</StatusBadge>
                    <p class="text-sm text-ink-muted">Terakhir berhasil {{ formatRelative(connection.last_success_at, now.getTime()) }}</p>
                    <Button v-if="can.manage" variant="text" size="inline" :disabled="busy !== null" @click="send('connect', 'post', route('shopify.connect'))">Periksa akses</Button>
                </div>
            </section>

            <Panel title="Produk terhubung" title-id="produk-terhubung" flush class="overflow-hidden">
                <p v-if="listings.length === 0" class="px-[25px] pb-[25px] text-base text-ink-muted">Belum ada produk yang terhubung.</p>
                <div v-else class="relative overflow-x-auto">
                    <table class="w-full text-base">
                        <caption class="sr-only">Stok pusat dibandingkan dengan stok hasil baca dari Shopify</caption>
                        <thead class="border-y border-line text-left text-[13px] text-ink-muted">
                            <tr>
                                <th scope="col" class="px-[25px] py-3 font-semibold">Produk</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Stok pusat</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Terbaca di Shopify</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                                <th v-if="can.manage" scope="col" class="px-[25px] py-3"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="l in visibleListings" :key="l.id" class="border-b border-line last:border-0">
                                <td class="px-[25px] py-3.5">
                                    <span class="flex min-w-[12rem] items-center gap-3">
                                        <ProductImage :src="l.image_url" :name="l.name" :category="l.category" size="sm" />
                                        <span class="min-w-0">
                                            <span class="block font-semibold text-ink">{{ l.name }}</span>
                                            <span class="block text-sm text-ink-muted">{{ l.sku }}</span>
                                        </span>
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-right text-[25px] font-bold leading-8 tabular-nums text-ink">{{ formatNumber(l.central_qty) }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                    <span class="block text-[25px] font-bold leading-8 tabular-nums text-ink">{{ formatNumber(l.shopify_qty) }}</span>
                                    <span class="block text-sm text-ink-muted">dibaca {{ formatRelative(l.read_at, now.getTime()) }}</span>
                                </td>
                                <td class="px-4 py-3.5">
                                    <StatusBadge :tone="statusView[l.status].tone">{{ statusView[l.status].label }}</StatusBadge>
                                    <p v-if="l.details_pending && !l.message" class="mt-1 text-sm text-ink-muted">Nama atau harga menunggu dikirim</p>
                                    <p v-if="l.message" class="mt-1 min-w-[14rem] max-w-sm text-sm text-ink-muted">{{ l.message }}</p>
                                </td>
                                <td v-if="can.manage" class="px-[25px] py-3.5 text-right">
                                    <ConfirmButton
                                        label="Putuskan"
                                        variant="text-muted"
                                        size="inline"
                                        :aria-label="`Putuskan ${l.name} dari Shopify`"
                                        :title="`Putuskan ${l.name}?`"
                                        description="Pesanan dan stok produk ini tidak lagi bertukar data dengan Shopify. Angka stok di kedua sisi tidak berubah."
                                        confirm-label="Putuskan"
                                        :processing="busy === `unlink-${l.id}`"
                                        @confirm="(done) => send(`unlink-${l.id}`, 'delete', route('shopify.unlink', { listing: l.id }), {}, done)"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="listings.length > SHORT_LIST" class="border-t border-line px-[25px] py-3">
                    <Button variant="text" size="inline" :aria-expanded="showAll" @click="showAll = !showAll">
                        {{ showAll ? 'Ringkas daftar' : `Tampilkan semua ${listings.length} produk` }}
                    </Button>
                </div>

                <!-- Konflik: sistem tidak menimpa apa pun sampai Owner memilih -->
                <div v-for="l in conflicts" :key="`konflik-${l.id}`" class="border-t border-line bg-status-habis-bg px-[25px] py-4">
                    <p class="font-semibold text-status-habis-fg">Stok {{ l.name }} berbeda. Angka mana yang benar?</p>
                    <div v-if="can.manage" class="mt-3 flex flex-wrap gap-2">
                        <Button variant="outline" :disabled="busy !== null" @click="send('resolve', 'post', route('shopify.resolve', { listing: l.id }), { source: 'selaras' })">
                            Pakai stok pusat ({{ formatNumber(l.central_qty) }})
                        </Button>
                        <Button variant="outline" :disabled="busy !== null || l.shopify_qty < 0" @click="send('resolve', 'post', route('shopify.resolve', { listing: l.id }), { source: 'shopify' })">
                            Pakai stok Shopify ({{ formatNumber(l.shopify_qty) }})
                        </Button>
                    </div>
                    <p v-else class="mt-1 text-sm text-status-habis-fg">Hanya Owner yang bisa memilih.</p>
                </div>
            </Panel>

            <Panel v-if="props.export && (props.export.missing || props.export.queued)" title="Kirim produk SELARAS ke Shopify" title-id="kirim-produk">
                <template v-if="props.export.missing" #action>
                    <ConfirmButton
                        :label="`Kirim ${props.export.missing} produk`"
                        :title="`Kirim ${props.export.missing} produk ke Shopify?`"
                        description="Produk dibuat di Shopify dengan SKU, nama, kategori, harga, dan stok yang sama dengan SELARAS, lalu langsung terhubung. Produk dengan SKU yang sudah ada di Shopify hanya dihubungkan."
                        confirm-label="Kirim ke Shopify"
                        :processing="busy === 'export'"
                        @confirm="(done) => send('export', 'post', route('shopify.export'), {}, done)"
                    />
                </template>
                <p v-if="props.export.queued" class="text-base text-ink" role="status">
                    {{ props.export.queued }} produk menunggu dibuat di Shopify{{ connection.monitor_alive ? ', dikerjakan bertahap oleh pemantau.' : '. Jalankan pemantau atau klik Tarik sekarang.' }}
                </p>
                <p v-else class="max-w-prose text-base text-ink-muted">{{ props.export.missing }} produk hanya ada di SELARAS dan belum bertukar data dengan Shopify.</p>
                <ul v-if="props.export.errors.length" class="mt-3 space-y-1 text-sm text-status-habis-fg">
                    <li v-for="e in props.export.errors" :key="e.sku"><span class="font-semibold">{{ e.sku }} {{ e.name }}:</span> {{ e.message }}</li>
                </ul>
            </Panel>

            <Panel v-if="can.manage" title="Ambil produk dari Shopify" title-id="hubungkan">
                <template #action>
                    <Button variant="outline" :disabled="busy !== null" @click="loadCatalog">
                        <LoaderCircle v-if="busy === 'catalog'" class="animate-spin" aria-hidden="true" />
                        <PackageSearch v-else aria-hidden="true" />
                        Baca produk dari Shopify
                    </Button>
                </template>
                <p class="max-w-prose text-base text-ink-muted">Produk dipasangkan lewat SKU yang sama. SKU yang belum ada di SELARAS dibuat otomatis dengan stok dari Shopify.</p>
                <p v-if="catalog?.error" class="mt-3 text-sm font-medium text-status-habis-fg" role="alert">{{ catalog.error }}</p>
                <p v-else-if="catalog && catalog.items.length === 0" class="mt-3 text-base text-ink">Semua produk di Shopify sudah terhubung.</p>
                <ul v-else-if="catalog" class="mt-4 overflow-hidden rounded-lg border border-line">
                    <li v-for="item in catalog.items" :key="item.variant_id" class="flex flex-col gap-3 border-t border-line px-4 py-3 first:border-t-0 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="font-semibold text-ink">{{ item.title }}</p>
                            <p class="text-sm text-ink-muted">{{ item.sku || 'Tanpa SKU' }} · {{ formatRupiah(item.price) }} · stok Shopify {{ item.available ?? '—' }}</p>
                            <p class="text-sm text-ink-muted">
                                {{ item.local_name ? `Dipasangkan dengan ${item.local_name}, stok pusat ${item.local_qty}` : 'Akan dibuat sebagai produk baru di SELARAS' }}
                            </p>
                        </div>
                        <Button :disabled="busy !== null || !item.sku" @click="link(item.variant_id)">
                            <LoaderCircle v-if="busy === item.variant_id" class="animate-spin" aria-hidden="true" /> Hubungkan
                        </Button>
                    </li>
                </ul>
            </Panel>

            <Panel v-if="logs" title="Riwayat pertukaran data" title-id="riwayat">
                <p v-if="logs.length === 0" class="text-base text-ink-muted">Belum ada pertukaran data.</p>
                <ol v-else class="divide-y divide-line">
                    <li v-for="log in logs" :key="log.id" class="flex gap-3 py-3 first:pt-0 last:pb-0">
                        <span class="mt-2 size-2 shrink-0 rounded-full" :class="dotClass[log.level]" aria-hidden="true" />
                        <div class="min-w-0 flex-1">
                            <p class="text-base text-ink">
                                {{ log.message }}
                                <Link v-if="log.order_id" :href="route('orders.show', { order: log.order_id })" class="whitespace-nowrap text-[13px] font-semibold text-daun-700 hover:underline">Lihat pesanan</Link>
                            </p>
                            <p class="text-sm tabular-nums text-ink-muted">
                                {{ clock.format(new Date(log.created_at)) }} · {{ log.actor }}
                                <span v-if="log.request_id" class="break-all"> · ID permintaan {{ log.request_id }}</span>
                            </p>
                        </div>
                    </li>
                </ol>
            </Panel>
        </template>
    </AppLayout>
</template>
