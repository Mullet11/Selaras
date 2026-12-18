<script setup lang="ts">
import ProductImage from '@/components/ProductImage.vue';
import Modal from '@/components/Modal.vue';
import OrderStatusBadge from '@/components/OrderStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatDelta, formatNumber, formatRupiah } from '@/composables/useFormat';
import { marketplaceStyle, shortMarketplaceName } from '@/composables/useMarketplace';
import type { OrderDetail, OrderMovement } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';

/**
 * Panel detail pesanan (desain Figma): kode, toko · tanggal, status, rincian item,
 * ringkasan pergerakan stok, tombol Batalkan / Retur (dengan konfirmasi).
 * Dipakai di samping daftar /orders dan di halaman detail /orders/{order}.
 */
const props = defineProps<{
    order: OrderDetail;
    movements: OrderMovement[];
    can: { cancel: boolean; return: boolean };
    detailLink?: boolean;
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
            <li v-for="item in order.items" :key="item.id" class="flex items-center justify-between gap-3 border-t border-line px-3 py-2.5 first:border-t-0">
                <span class="flex min-w-0 items-center gap-3 text-ink">
                    <ProductImage :src="item.image_url" :name="item.name ?? 'Produk'" :category="item.category" size="sm" />
                    <span class="min-w-0">{{ item.name }} × {{ formatNumber(item.qty) }}</span>
                </span>
                <span class="whitespace-nowrap tabular-nums text-ink">{{ formatRupiah(item.subtotal) }}</span>
            </li>
            <li class="flex justify-between gap-3 border-t border-line bg-canvas/50 px-3 py-2.5 font-semibold">
                <span>Total</span>
                <span class="whitespace-nowrap tabular-nums">{{ formatRupiah(order.total) }}</span>
            </li>
        </ul>

        <div class="mt-4 rounded-md border border-line bg-canvas px-3 py-3">
            <h3 class="mb-1 text-[13px] font-semibold text-ink">Ringkasan pergerakan stok</h3>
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
        <Link v-if="detailLink" :href="route('orders.show', { order: order.id })" class="mt-4 inline-block text-[13px] font-semibold text-daun-700 hover:underline">
            Buka halaman detail
        </Link>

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
    </article>
</template>
