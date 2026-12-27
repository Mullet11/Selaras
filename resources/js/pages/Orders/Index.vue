<script setup lang="ts">
import DataTable from '@/components/DataTable.vue';
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import EmptyState from '@/components/EmptyState.vue';
import FilterSelect from '@/components/FilterSelect.vue';
import MarketplaceChip from '@/components/MarketplaceChip.vue';
import OrderDetailPanel from '@/components/OrderDetailPanel.vue';
import OrderStatusBadge from '@/components/OrderStatusBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatNumber, formatRupiah, formatShortDateTime } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LaravelPaginator, MarketplaceOption, Option, OrderDetailProps, OrderRow, TableColumn } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Receipt } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    orders: LaravelPaginator<OrderRow>;
    marketplaces: MarketplaceOption[];
    statuses: Option[];
    filters: { marketplace: string | number; status: string; from: string; to: string };
    selected: OrderDetailProps | null;
}>();

// Pilih baris → muat ulang hanya panel detail (?selected=ID), daftar dan filter tetap
function select(id: number) {
    if (props.selected?.order.id === id) return;
    const query = Object.fromEntries(Object.entries(props.filters).filter(([, v]) => v !== '' && v !== null));
    const pageNo = props.orders.current_page > 1 ? { page: props.orders.current_page } : {};
    router.get(
        route('orders.index'),
        { ...query, ...pageNo, selected: id },
        { only: ['selected'], preserveState: true, preserveScroll: true, replace: true },
    );
}

const filter = ref({ ...props.filters });
const hasFilters = computed(() => Object.values(props.filters).some((v) => v !== '' && v !== null));

function applyFilters() {
    const query = Object.fromEntries(Object.entries(filter.value).filter(([, v]) => v !== '' && v !== null));
    router.get(route('orders.index'), query, { preserveState: true, preserveScroll: true, replace: true });
}

function resetFilters() {
    filter.value = { marketplace: '', status: '', from: '', to: '' };
    applyFilters();
}

const columns: TableColumn[] = [
    { key: 'code', label: 'No. pesanan' },
    { key: 'marketplace', label: 'Toko' },
    { key: 'created_at', label: 'Waktu' },
    { key: 'item_qty', label: 'Item', align: 'right' },
    { key: 'total', label: 'Total', align: 'right' },
    { key: 'status', label: 'Status', align: 'right' },
];
</script>

<template>
    <Head title="Pesanan" />

    <AppLayout :breadcrumbs="[{ title: 'Pesanan', href: '/orders' }]">
        <PageHeader title="Pesanan">
            <div class="grid w-full gap-3 sm:flex sm:w-auto sm:flex-wrap sm:items-center sm:justify-end">
                <FilterSelect
                    id="filter-marketplace"
                    v-model="filter.marketplace"
                    label="Toko"
                    hide-label
                    placeholder="Semua toko"
                    :options="marketplaces.map((m) => ({ value: m.id, label: m.name }))"
                    class="sm:w-40"
                    @change="applyFilters"
                />
                <FilterSelect
                    id="filter-status"
                    v-model="filter.status"
                    label="Status"
                    hide-label
                    placeholder="Semua status"
                    :options="statuses"
                    class="sm:w-40"
                    @change="applyFilters"
                />
                <DateRangeFilter v-model:from="filter.from" v-model:to="filter.to" compact class="sm:w-[22rem]" @change="applyFilters" />
                <Button v-if="hasFilters" variant="text" size="inline" @click="resetFilters">Hapus filter</Button>
            </div>
        </PageHeader>

        <EmptyState
            v-if="orders.data.length === 0 && hasFilters"
            title="Tidak ada pesanan yang cocok"
            description="Coba ubah toko, status, atau rentang tanggal."
        >
            <Button variant="outline" @click="resetFilters">Hapus filter</Button>
        </EmptyState>

        <EmptyState
            v-else-if="orders.data.length === 0"
            :icon="Receipt"
            title="Belum ada pesanan"
            description="Pesanan yang masuk di Shopify akan tampil di sini setelah ditarik."
        >
            <Button as-child><Link :href="route('shopify.index')">Buka Integrasi Shopify</Link></Button>
        </EmptyState>

        <div v-else class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22.5rem]">
            <div class="min-w-0">
                <DataTable
                    :columns="columns"
                    :rows="orders.data as unknown as Record<string, unknown>[]"
                    row-key="id"
                    caption="Daftar pesanan. Pilih nomor pesanan untuk melihat rinciannya di panel samping."
                    :col-class="{ code: 'whitespace-nowrap font-semibold', created_at: 'whitespace-nowrap text-ink-muted', total: 'whitespace-nowrap' }"
                    :selected-key="selected?.order.id"
                    clickable
                    @row-click="(row) => select(row.id as number)"
                >
                    <template #cell-code="{ row }">
                        <button
                            type="button"
                            class="rounded-sm text-left font-semibold text-ink underline-offset-4 hover:text-daun-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                            :aria-pressed="selected?.order.id === row.id"
                            @click.stop="select(row.id as number)"
                        >
                            {{ row.code }}
                        </button>
                    </template>
                    <template #cell-marketplace="{ row }">
                        <MarketplaceChip
                            :code="(row as unknown as OrderRow).marketplace.code"
                            :name="(row as unknown as OrderRow).marketplace.name"
                            :show-name="false"
                        />
                    </template>
                    <!-- Tanggal ringkas agar tabel muat di samping panel detail; lengkapnya di tooltip -->
                    <template #cell-created_at="{ row }">
                        <span :title="formatDateTime(row.created_at as string)">{{ formatShortDateTime(row.created_at as string) }}</span>
                    </template>
                    <template #cell-item_qty="{ row }">{{ formatNumber(row.item_qty as number) }}</template>
                    <template #cell-total="{ row }">{{ formatRupiah(row.total as number) }}</template>
                    <template #cell-status="{ row }">
                        <OrderStatusBadge :status="(row as unknown as OrderRow).status" :label="row.status_label as string" />
                    </template>
                </DataTable>

                <p class="mt-3 text-sm text-ink-muted">Menampilkan {{ orders.from }}–{{ orders.to }} dari {{ orders.total }} pesanan</p>
                <Pagination :links="orders.links" />
            </div>

            <OrderDetailPanel v-if="selected" :key="selected.order.id" class="xl:sticky xl:top-6" v-bind="selected" detail-link />
        </div>
    </AppLayout>
</template>
