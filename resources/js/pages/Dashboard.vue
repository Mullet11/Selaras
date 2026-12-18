<script setup lang="ts">
import MarketplaceChip from '@/components/MarketplaceChip.vue';
import OrderStatusBadge from '@/components/OrderStatusBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import ProductImage from '@/components/ProductImage.vue';
import Panel from '@/components/Panel.vue';
import RestockModal from '@/components/RestockModal.vue';
import SalesChart from '@/components/SalesChart.vue';
import StatCard from '@/components/StatCard.vue';
import { Button } from '@/components/ui/button';
import { formatDelta, formatNumber, formatRupiah } from '@/composables/useFormat';
import { marketplaceStyle } from '@/composables/useMarketplace';
import { stockStatus } from '@/composables/useStockStatus';
import AppLayout from '@/layouts/AppLayout.vue';
import type { OrderStatus, SharedData, StockRow } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { CircleCheck } from 'lucide-vue-next';
import { computed, ref } from 'vue';

type Activity = { id: number; created_at: string | null; user: string | null; product: string | null; source_label: string; marketplace_code: string | null; delta: number };
type RecentOrder = { id: number; code: string; marketplace_code: string; marketplace_name: string; created_at: string | null; item_qty: number; total: number; status: OrderStatus; status_label: string };

const props = defineProps<{
    stats: { products: number; low: number; empty: number; ordersToday: number };
    chart: { days: string[]; series: { code: string; name: string; data: number[] }[] };
    lowStock: { total: number; items: StockRow[] };
    activity: Activity[] | null;
    recentOrders: RecentOrder[] | null;
    today: string;
}>();

const page = usePage<SharedData>();
const can = computed(() => page.props.auth.can);

const todayLabel = computed(() => new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(props.today)));
const timeFormatter = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit' });
const time = (iso: string | null) => (iso ? timeFormatter.format(new Date(iso)) : '—');

const barClass = { aman: 'bg-status-aman-bar', menipis: 'bg-status-menipis-bar', habis: 'bg-status-habis-bar' };
const qtyClass = { aman: 'text-ink', menipis: 'text-status-menipis-fg', habis: 'text-status-habis-fg' };
const linkClass = 'text-[13px] font-semibold text-daun-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus rounded-sm';

const selected = ref<StockRow | null>(null);
const restockOpen = ref(false);
function openRestock(row: StockRow) {
    selected.value = row;
    restockOpen.value = true;
}
</script>

<template>
    <Head title="Dasbor" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/' }]">
        <PageHeader title="Dasbor">
            <p class="text-base text-ink-muted">Hari ini, {{ todayLabel }}</p>
        </PageHeader>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatCard label="Total produk" :value="stats.products" :href="route('products.index')" />
            <StatCard label="Stok menipis" :value="stats.low" tone="menipis" :href="route('stock.index', { status: 'menipis' })" />
            <StatCard label="Stok habis" :value="stats.empty" tone="habis" :href="route('stock.index', { status: 'habis' })" />
            <StatCard label="Pesanan hari ini" :value="stats.ordersToday" :href="route('orders.index')" />
        </div>

        <SalesChart title="Penjualan 7 hari per marketplace" :days="chart.days" :series="chart.series" />

        <div class="grid gap-6 lg:grid-cols-2">
            <Panel title="Perlu restok" title-id="perlu-restok">
                <template #action>
                    <Link v-if="lowStock.total > 0" :href="route('stock.index', { status: 'menipis' })" :class="linkClass">Lihat semua ({{ lowStock.total }})</Link>
                </template>
                <p v-if="lowStock.items.length === 0" class="flex items-center gap-2 text-sm text-status-aman-fg">
                    <CircleCheck class="size-4" aria-hidden="true" /> Semua stok di atas batas minimum.
                </p>
                <ul v-else class="overflow-hidden rounded-lg border border-line">
                    <li
                        v-for="item in lowStock.items"
                        :key="item.id"
                        class="relative flex items-center justify-between gap-3 border-t border-line py-3 pl-6 pr-4 first:border-t-0"
                    >
                        <span class="absolute inset-y-0 left-0 w-2" :class="barClass[stockStatus(item.quantity, item.min_stock)]" aria-hidden="true" />
                        <ProductImage :src="item.image_url" :name="item.name" :category="item.category" size="sm" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-base font-semibold text-ink">{{ item.name }}</span>
                            <span class="block text-sm text-ink-muted">{{ item.sku }} · Min {{ formatNumber(item.min_stock) }}</span>
                        </span>
                        <span class="text-lg font-bold tabular-nums" :class="qtyClass[stockStatus(item.quantity, item.min_stock)]">
                            <span class="sr-only">Stok </span>{{ formatNumber(item.quantity) }}
                        </span>
                        <Button v-if="can?.manageStock" size="sm" variant="outline" @click="openRestock(item)">Restok</Button>
                    </li>
                </ul>
            </Panel>

            <Panel v-if="activity" title="Aktivitas stok terakhir" title-id="aktivitas">
                <template #action>
                    <Link v-if="can?.viewAudit" :href="route('audit.index')" :class="linkClass">Buka audit log</Link>
                </template>
                <p v-if="activity.length === 0" class="text-sm text-ink-muted">Belum ada aktivitas. Perubahan stok akan tampil di sini.</p>
                <ul v-else class="overflow-hidden rounded-lg border border-line">
                    <li v-for="a in activity" :key="a.id" class="flex items-center gap-3 border-t border-line px-4 py-3 first:border-t-0">
                        <span class="w-12 shrink-0 text-sm tabular-nums text-ink-muted">{{ time(a.created_at) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-base font-semibold text-ink">{{ a.product }}</span>
                            <span class="block truncate text-sm text-ink-muted">
                                {{ a.source_label }}<template v-if="a.marketplace_code"> {{ marketplaceStyle(a.marketplace_code).initial }}</template> · {{ a.user ?? '—' }}
                            </span>
                        </span>
                        <span class="text-base font-semibold tabular-nums" :class="a.delta < 0 ? 'text-status-habis-fg' : 'text-status-aman-fg'">{{ formatDelta(a.delta) }}</span>
                    </li>
                </ul>
            </Panel>

            <Panel v-else-if="recentOrders" title="Pesanan terbaru" title-id="pesanan-terbaru">
                <template #action>
                    <Link :href="route('orders.index')" :class="linkClass">Lihat semua pesanan</Link>
                </template>
                <p v-if="recentOrders.length === 0" class="text-sm text-ink-muted">Belum ada pesanan. Pesanan simulasi akan tampil di sini.</p>
                <ul v-else class="overflow-hidden rounded-lg border border-line">
                    <li v-for="o in recentOrders" :key="o.id" class="flex items-center gap-3 border-t border-line px-4 py-3 first:border-t-0">
                        <MarketplaceChip :code="o.marketplace_code" :name="o.marketplace_name" :show-name="false" />
                        <span class="min-w-0 flex-1">
                            <Link :href="route('orders.show', { order: o.id })" class="text-base font-semibold text-ink hover:text-daun-700 hover:underline">{{ o.code }}</Link>
                            <span class="block text-sm text-ink-muted">{{ time(o.created_at) }} · {{ formatNumber(o.item_qty) }} barang · {{ formatRupiah(o.total) }}</span>
                        </span>
                        <OrderStatusBadge :status="o.status" :label="o.status_label" />
                    </li>
                </ul>
            </Panel>
        </div>

        <RestockModal v-model:open="restockOpen" :row="selected" />
    </AppLayout>
</template>
