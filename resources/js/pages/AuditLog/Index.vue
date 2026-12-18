<script setup lang="ts">
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import EmptyState from '@/components/EmptyState.vue';
import FilterSelect from '@/components/FilterSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatusBadge, { type BadgeTone } from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatDelta, formatNumber } from '@/composables/useFormat';
import { marketplaceStyle } from '@/composables/useMarketplace';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LaravelPaginator, MovementRow, Option } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { History, Lock } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    movements: LaravelPaginator<MovementRow>;
    products: { id: number; name: string }[];
    users: { id: number; name: string }[];
    sources: Option[];
    filters: { product: string | number; user: string | number; source: string; from: string; to: string };
}>();

const filter = ref({ ...props.filters });
const hasFilters = computed(() => Object.values(props.filters).some((v) => v !== '' && v !== null));

function applyFilters() {
    const query = Object.fromEntries(Object.entries(filter.value).filter(([, v]) => v !== '' && v !== null));
    router.get(route('audit.index'), query, { preserveState: true, preserveScroll: true, replace: true });
}
function resetFilters() {
    filter.value = { product: '', user: '', source: '', from: '', to: '' };
    applyFilters();
}

// Waktu lengkap sampai detik: "17 Des, 13:42:11"
const timeFormatter = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
const fullTime = (iso: string | null) => (iso ? timeFormatter.format(new Date(iso)).replace(/\./g, ':').replace(' pukul', ',') : '—');

const actionLabel: Record<string, string> = {
    initial: 'Stok awal',
    restock: 'Tambah stok gudang',
    adjustment: 'Penyesuaian stok',
    order: 'Pengurangan stok',
    cancel: 'Pembatalan pesanan',
    return: 'Pengembalian retur',
};
const sourceTone: Record<string, BadgeTone> = { restock: 'green', return: 'yellow', adjustment: 'blue', cancel: 'red', order: 'neutral', initial: 'neutral' };

function sourceBadge(m: MovementRow): string {
    return m.marketplace_code ? `${m.source_label} ${marketplaceStyle(m.marketplace_code).initial}` : m.source_label;
}

function sourceDetail(m: MovementRow): string {
    if (m.order_code) return `${m.order_code}${m.marketplace_code ? ` (${marketplaceStyle(m.marketplace_code).initial})` : ''}`;
    if (m.reason) return m.reason;
    return '';
}
</script>

<template>
    <Head title="Audit Log" />

    <AppLayout :breadcrumbs="[{ title: 'Audit Log', href: '/audit-log' }]">
        <PageHeader title="Audit Log">
            <template #subtitle>
                <span class="inline-flex items-center gap-1.5"><Lock class="size-4" aria-hidden="true" /> Catatan ini tidak dapat diubah</span>
            </template>
            <div class="grid w-full gap-3 sm:flex sm:w-auto sm:flex-wrap sm:items-center sm:justify-end">
                <DateRangeFilter v-model:from="filter.from" v-model:to="filter.to" compact class="sm:w-[22rem]" @change="applyFilters" />
                <FilterSelect
                    id="filter-user"
                    v-model="filter.user"
                    label="Pengguna"
                    hide-label
                    placeholder="Semua pengguna"
                    :options="users.map((u) => ({ value: u.id, label: u.name }))"
                    class="sm:w-44"
                    @change="applyFilters"
                />
                <FilterSelect
                    id="filter-product"
                    v-model="filter.product"
                    label="Produk"
                    hide-label
                    placeholder="Semua produk"
                    :options="products.map((p) => ({ value: p.id, label: p.name }))"
                    class="sm:w-44"
                    @change="applyFilters"
                />
                <FilterSelect id="filter-source" v-model="filter.source" label="Sumber" hide-label placeholder="Semua sumber" :options="sources" class="sm:w-40" @change="applyFilters" />
                <Button v-if="hasFilters" variant="text" size="inline" @click="resetFilters">Hapus filter</Button>
            </div>
        </PageHeader>

        <EmptyState v-if="movements.data.length === 0 && hasFilters" title="Tidak ada catatan yang cocok" description="Coba ubah pengguna, produk, sumber, atau rentang tanggal.">
            <Button variant="outline" @click="resetFilters">Hapus filter</Button>
        </EmptyState>
        <EmptyState v-else-if="movements.data.length === 0" :icon="History" title="Belum ada catatan" description="Setiap perubahan stok akan tercatat di sini." />

        <div v-else>
            <!-- Desktop/tablet: tabel -->
            <div class="hidden overflow-x-auto rounded-lg border border-line bg-surface md:block">
                <table class="w-full text-base">
                    <caption class="sr-only">Audit log pergerakan stok, terbaru di atas</caption>
                    <thead class="border-b border-line text-left text-[13px] text-ink-muted">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Waktu</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Pengguna</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Aksi</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Produk</th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Perubahan</th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Sumber</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in movements.data" :key="m.id" class="border-b border-line last:border-0">
                            <td class="whitespace-nowrap px-4 py-3.5 text-sm tabular-nums text-ink-muted">{{ fullTime(m.created_at) }}</td>
                            <td class="px-4 py-3.5 font-semibold text-ink">{{ m.user ?? 'Sistem' }}</td>
                            <td class="px-4 py-3.5 text-ink">
                                {{ m.reason || actionLabel[m.source] || m.source_label }}
                                <p v-if="m.note && !m.order_id" class="text-sm text-ink-muted">{{ m.note }}</p>
                            </td>
                            <td class="px-4 py-3.5 text-ink">{{ m.product }}</td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-right tabular-nums">
                                {{ formatNumber(m.qty_before) }} → {{ formatNumber(m.qty_after) }}
                                <span class="block text-sm font-semibold" :class="m.delta < 0 ? 'text-status-habis-fg' : 'text-status-aman-fg'">{{ formatDelta(m.delta) }}</span>
                            </td>
                            <td class="px-4 py-3.5 text-right">
                                <Link v-if="m.order_id" :href="route('orders.show', { order: m.order_id })" class="rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus" :title="m.order_code ?? undefined">
                                    <StatusBadge :tone="sourceTone[m.source] ?? 'neutral'">{{ sourceBadge(m) }}</StatusBadge>
                                    <span class="sr-only"> ({{ m.order_code }})</span>
                                </Link>
                                <StatusBadge v-else :tone="sourceTone[m.source] ?? 'neutral'">{{ sourceBadge(m) }}</StatusBadge>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- HP: kartu -->
            <ul class="divide-y divide-line rounded-lg border border-line bg-surface md:hidden">
                <li v-for="m in movements.data" :key="m.id" class="p-4 text-sm">
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="font-semibold text-ink">{{ m.product }}</p>
                        <p class="font-semibold tabular-nums" :class="m.delta < 0 ? 'text-status-habis-fg' : 'text-status-aman-fg'">{{ formatDelta(m.delta) }}</p>
                    </div>
                    <dl class="mt-1 grid grid-cols-[auto,1fr] gap-x-3 text-ink-muted">
                        <dt>Stok</dt>
                        <dd class="text-right tabular-nums">{{ formatNumber(m.qty_before) }} → {{ formatNumber(m.qty_after) }}</dd>
                        <dt>Sumber</dt>
                        <dd class="text-right">{{ m.source_label }}{{ sourceDetail(m) ? `: ${sourceDetail(m)}` : '' }}</dd>
                        <dt>Oleh</dt>
                        <dd class="text-right">{{ m.user ?? '—' }}</dd>
                        <dt>Waktu</dt>
                        <dd class="text-right">{{ formatDateTime(m.created_at) }}</dd>
                    </dl>
                </li>
            </ul>

            <p class="mt-3 text-sm text-ink-muted">Menampilkan {{ movements.from }}–{{ movements.to }} dari {{ movements.total }} catatan</p>
            <Pagination :links="movements.links" />
        </div>
    </AppLayout>
</template>
