<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import OrderStatusBadge from '@/components/OrderStatusBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatDelta, formatNumber, formatRupiah } from '@/composables/useFormat';
import { marketplaceStyle, shortMarketplaceName } from '@/composables/useMarketplace';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, OrderStatus } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, LoaderCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';

type Item = { id: number; product_id: number; name: string | null; sku: string | null; qty: number; unit_price: number; subtotal: number; current_qty: number };
type Movement = { id: number; created_at: string | null; product: string | null; source_label: string; qty_before: number; qty_after: number; delta: number };

const props = defineProps<{
    order: {
        id: number;
        code: string;
        marketplace: MarketplaceOption;
        created_by: string | null;
        created_at: string | null;
        cancelled_at: string | null;
        status: OrderStatus;
        status_label: string;
        total: number;
        items: Item[];
    };
    movements: Movement[];
    can: { cancel: boolean; return: boolean };
}>();

type Action = 'cancel' | 'return';
const action = ref<Action | null>(null);
const modalOpen = computed({
    get: () => action.value !== null,
    set: (v: boolean) => {
        if (!v) action.value = null;
    },
});

const form = useForm({});

const copy = computed(() =>
    action.value === 'cancel'
        ? { title: `Batalkan ${props.order.code}?`, confirm: 'Batalkan pesanan' }
        : { title: `Catat retur ${props.order.code}?`, confirm: 'Simpan retur' },
);

function submit() {
    if (!action.value) return;
    const name = action.value === 'cancel' ? 'orders.cancel' : 'orders.return';
    form.post(route(name, { order: props.order.id }), {
        preserveScroll: true,
        onFinish: () => (action.value = null),
    });
}

const finishedLabel = computed(() => (props.order.status === 'cancelled' ? 'Dibatalkan' : 'Diretur'));
</script>

<template>
    <Head :title="`Pesanan ${order.code}`" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Pesanan', href: '/orders' },
            { title: order.code, href: `/orders/${order.id}` },
        ]"
    >
        <PageHeader title="Pesanan">
            <Link :href="route('orders.index')" class="inline-flex items-center gap-1 text-[13px] font-semibold text-daun-700 hover:underline">
                <ArrowLeft class="size-4" aria-hidden="true" /> Kembali ke daftar pesanan
            </Link>
        </PageHeader>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_25rem]">
            <!-- Kiri: rincian barang -->
            <section class="overflow-hidden rounded-lg border border-line bg-surface" aria-labelledby="barang">
                <h2 id="barang" class="px-[25px] pb-4 pt-[25px] text-lg font-bold leading-[26px] text-ink">Barang</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-base">
                        <caption class="sr-only">Barang dalam pesanan {{ order.code }}</caption>
                        <thead class="border-y border-line text-left text-[13px] text-ink-muted">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Produk</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Jumlah × harga</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in order.items" :key="item.id" class="border-b border-line">
                                <td class="px-4 py-3.5">
                                    <p class="font-semibold text-ink">{{ item.name }}</p>
                                    <p class="text-sm text-ink-muted">{{ item.sku }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right tabular-nums">{{ formatNumber(item.qty) }} × {{ formatRupiah(item.unit_price) }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right tabular-nums">{{ formatRupiah(item.subtotal) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row" colspan="2" class="px-4 py-3.5 text-left font-semibold">Total</th>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right text-lg font-bold tabular-nums">{{ formatRupiah(order.total) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <!-- Kanan: panel detail (Figma) -->
            <article class="rounded-lg border border-line bg-surface p-[25px]" aria-labelledby="kode-pesanan">
                <header class="flex items-start justify-between gap-3 border-b border-line pb-4">
                    <div class="min-w-0">
                        <h2 id="kode-pesanan" class="text-lg font-bold leading-[26px] text-ink">{{ order.code }}</h2>
                        <p class="mt-0.5 flex items-center gap-1.5 text-sm text-ink-muted">
                            <span
                                class="inline-flex size-5 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold text-white"
                                :class="marketplaceStyle(order.marketplace.code).bg"
                                aria-hidden="true"
                                >{{ marketplaceStyle(order.marketplace.code).initial }}</span
                            >
                            {{ shortMarketplaceName(order.marketplace.name) }} · {{ formatDateTime(order.created_at) }}
                        </p>
                        <p class="text-sm text-ink-muted">Dibuat oleh {{ order.created_by ?? '—' }}</p>
                        <p v-if="order.cancelled_at" class="text-sm text-ink-muted">{{ finishedLabel }} {{ formatDateTime(order.cancelled_at) }}</p>
                    </div>
                    <OrderStatusBadge :status="order.status" :label="order.status_label" />
                </header>

                <h3 class="mb-2 mt-4 text-[13px] font-semibold text-ink-muted">Rincian item</h3>
                <ul class="overflow-hidden rounded-md border border-line text-base">
                    <li v-for="item in order.items" :key="item.id" class="flex justify-between gap-3 border-t border-line px-3 py-2.5 first:border-t-0">
                        <span class="min-w-0 text-ink">{{ item.name }} × {{ formatNumber(item.qty) }}</span>
                        <span class="whitespace-nowrap tabular-nums text-ink">{{ formatRupiah(item.subtotal) }}</span>
                    </li>
                </ul>

                <div class="mt-4 rounded-md border border-line bg-canvas px-3 py-3" aria-labelledby="riwayat">
                    <h3 id="riwayat" class="mb-1 text-[13px] font-semibold text-ink">Ringkasan pergerakan stok</h3>
                    <p v-if="movements.length === 0" class="text-sm text-ink-muted">Belum ada pergerakan stok.</p>
                    <ul v-else class="grid gap-1 text-sm text-ink-muted">
                        <li v-for="m in movements" :key="m.id">
                            <span class="font-semibold text-ink">{{ m.source_label }}</span> · {{ m.product }}: {{ formatNumber(m.qty_before) }} → {{ formatNumber(m.qty_after) }}
                            <span class="font-semibold tabular-nums" :class="m.delta < 0 ? 'text-status-habis-fg' : 'text-status-aman-fg'">({{ formatDelta(m.delta) }})</span>
                            <span class="block text-xs">{{ formatDateTime(m.created_at) }}</span>
                        </li>
                    </ul>
                </div>

                <footer v-if="can.cancel || can.return" class="mt-5 grid grid-cols-2 gap-3">
                    <Button v-if="can.cancel" variant="destructive" size="header" :class="can.return ? '' : 'col-span-2'" @click="action = 'cancel'">Batalkan pesanan</Button>
                    <Button v-if="can.return" variant="outline" size="header" :class="can.cancel ? '' : 'col-span-2'" @click="action = 'return'">Retur</Button>
                </footer>
            </article>
        </div>

        <Modal v-model:open="modalOpen" :title="copy.title">
            <ul class="grid gap-2 text-sm">
                <li v-for="item in order.items" :key="item.id">
                    Stok <strong>{{ item.name }}</strong> akan kembali dari {{ formatNumber(item.current_qty) }} menjadi
                    <strong>{{ formatNumber(item.current_qty + item.qty) }}</strong> di semua toko.
                </li>
            </ul>
            <p class="mt-3 text-sm text-ink-muted">Status pesanan menjadi {{ action === 'cancel' ? 'Dibatalkan' : 'Diretur' }} dan tidak bisa diproses lagi.</p>

            <template #footer>
                <Button type="button" variant="outline" @click="action = null">Kembali</Button>
                <Button type="button" :variant="action === 'cancel' ? 'destructive' : 'default'" :disabled="form.processing" @click="submit">
                    <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                    {{ form.processing ? 'Memproses…' : copy.confirm }}
                </Button>
            </template>
        </Modal>
    </AppLayout>
</template>
