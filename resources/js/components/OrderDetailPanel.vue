<script setup lang="ts">
import ProductImage from '@/components/ProductImage.vue';
import OrderStatusBadge from '@/components/OrderStatusBadge.vue';
import { formatDateTime, formatDelta, formatNumber, formatRupiah } from '@/composables/useFormat';
import { marketplaceStyle } from '@/composables/useMarketplace';
import type { OrderDetail, OrderMovement } from '@/types';
import { Link } from '@inertiajs/vue3';

/**
 * Panel detail pesanan (desain Figma): kode, toko · tanggal, status, rincian item,
 * ringkasan pergerakan stok. Hanya baca: pesanan dibatalkan di Shopify, lalu ditarik ke sini.
 * Dipakai di samping daftar /orders dan di halaman detail /orders/{order}.
 */
defineProps<{
    order: OrderDetail;
    movements: OrderMovement[];
    detailLink?: boolean;
}>();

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
                    {{ order.marketplace.name }} · {{ formatDateTime(order.created_at) }}
                </p>
                <p class="text-sm text-ink-muted">{{ order.external_status ?? 'Status di Shopify belum terbaca' }}</p>
                <p v-if="order.cancelled_at" class="text-sm text-ink-muted">Dibatalkan {{ formatDateTime(order.cancelled_at) }}</p>
            </div>
            <OrderStatusBadge :status="order.status" :label="order.status_label" />
        </header>

        <p v-if="order.review_note" class="mt-4 rounded-md px-3 py-2.5 text-sm" :class="order.status === 'needs_review' ? 'bg-status-menipis-bg text-status-menipis-fg' : 'bg-canvas text-ink-muted'">
            {{ order.review_note }}
        </p>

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

        <Link v-if="detailLink" :href="route('orders.show', { order: order.id })" class="mt-4 inline-block text-[13px] font-semibold text-daun-700 hover:underline">
            Buka halaman detail
        </Link>

    </article>
</template>
