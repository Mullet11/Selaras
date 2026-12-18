<script setup lang="ts">
import OrderDetailPanel from '@/components/OrderDetailPanel.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatNumber, formatRupiah } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import type { OrderDetail, OrderMovement } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';

defineProps<{
    order: OrderDetail;
    movements: OrderMovement[];
    can: { cancel: boolean; return: boolean };
}>();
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
            <Link :href="route('orders.index', { selected: order.id })" class="inline-flex items-center gap-1 text-[13px] font-semibold text-daun-700 hover:underline">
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

            <OrderDetailPanel :order="order" :movements="movements" :can="can" />
        </div>
    </AppLayout>
</template>
