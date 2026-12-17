<script setup lang="ts">
import ConfirmButton from '@/components/ConfirmButton.vue';
import DataTable from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import StockBadge from '@/components/StockBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatNumber, formatRupiah } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Paginated, Product, SharedData, TableColumn } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { Package, Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    products: Paginated<Product>;
    categories: string[];
    filters: { q: string; category: string };
    canArchive: boolean;
}>();

const page = usePage<SharedData>();
const canManage = computed(() => !!page.props.auth.can?.manageProducts);

// Pencarian & filter disimpan di query string agar bisa dibagikan dan tetap saat dimuat ulang
const q = ref(props.filters.q);
const category = ref(props.filters.category);

function applyFilters() {
    router.get(
        route('products.index'),
        { q: q.value || undefined, category: category.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
const debouncedSearch = useDebounceFn(applyFilters, 350);

function resetFilters() {
    q.value = '';
    category.value = '';
    applyFilters();
}

const hasFilters = computed(() => !!(props.filters.q || props.filters.category));

const columns = computed<TableColumn[]>(() => [
    { key: 'sku', label: 'SKU' },
    { key: 'name', label: 'Nama' },
    { key: 'category', label: 'Kategori' },
    { key: 'price', label: 'Harga', align: 'right' },
    { key: 'quantity', label: 'Stok', align: 'right' },
    ...(canManage.value ? [{ key: 'actions', label: 'Aksi', align: 'right' as const }] : []),
]);

const archiveForm = useForm({});
function archive(product: Product, done: () => void) {
    archiveForm.delete(route('products.destroy', { product: product.id }), { preserveScroll: true, onFinish: done });
}
</script>

<template>
    <Head title="Produk" />

    <AppLayout :breadcrumbs="[{ title: 'Produk', href: '/products' }]">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-bold text-ink">Produk</h1>
            <Button v-if="canManage" as-child>
                <Link :href="route('products.create')"><Plus aria-hidden="true" /> Tambah produk</Link>
            </Button>
        </div>

        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1">
                <label for="q" class="mb-1 block text-sm font-semibold text-ink">Cari</label>
                <Input id="q" v-model="q" type="search" placeholder="Cari nama atau SKU…" class="h-10 bg-surface" @input="debouncedSearch" />
            </div>
            <div class="sm:w-56">
                <label for="category" class="mb-1 block text-sm font-semibold text-ink">Kategori</label>
                <select
                    id="category"
                    v-model="category"
                    class="h-10 w-full rounded-md border border-input bg-surface px-3 text-base focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring md:text-sm"
                    @change="applyFilters"
                >
                    <option value="">Semua kategori</option>
                    <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
                </select>
            </div>
        </div>

        <EmptyState
            v-if="products.data.length === 0 && hasFilters"
            title="Tidak ada produk yang cocok"
            :description="filters.q ? `Tidak ada produk yang cocok dengan '${filters.q}'.` : 'Tidak ada produk di kategori ini.'"
        >
            <Button variant="outline" @click="resetFilters">Hapus filter</Button>
        </EmptyState>

        <EmptyState
            v-else-if="products.data.length === 0"
            :icon="Package"
            title="Belum ada produk"
            description="Tambahkan produk pertama agar stoknya bisa disinkronkan."
        >
            <Button v-if="canManage" as-child><Link :href="route('products.create')">Tambah produk</Link></Button>
        </EmptyState>

        <template v-else>
            <DataTable :columns="columns" :rows="products.data as unknown as Record<string, unknown>[]" row-key="id" caption="Daftar produk">
                <template #cell-price="{ row }">{{ formatRupiah(row.price as number) }}</template>
                <template #cell-quantity="{ row }">
                    <span class="inline-flex items-center gap-2">
                        <span class="font-semibold tabular-nums">{{ formatNumber((row.quantity as number) ?? 0) }}</span>
                        <StockBadge :quantity="(row.quantity as number) ?? 0" :min-stock="row.min_stock as number" />
                    </span>
                </template>
                <template #cell-actions="{ row }">
                    <span class="inline-flex flex-wrap justify-end gap-2">
                        <Button variant="outline" size="sm" as-child>
                            <Link :href="route('products.edit', { product: row.id as number })">Ubah</Link>
                        </Button>
                        <ConfirmButton
                            v-if="canArchive"
                            label="Arsipkan"
                            :title="`Arsipkan ${row.name}?`"
                            description="Produk tidak tampil lagi di daftar dan tidak bisa dipesan. Riwayat stok dan pesanannya tetap tersimpan."
                            confirm-label="Arsipkan produk"
                            :processing="archiveForm.processing"
                            @confirm="(done) => archive(row as unknown as Product, done)"
                        />
                    </span>
                </template>
            </DataTable>

            <p class="mt-3 text-sm text-ink-muted">
                Menampilkan {{ products.meta.from }}–{{ products.meta.to }} dari {{ products.meta.total }} produk
            </p>
            <Pagination :links="products.meta.links" />
        </template>
    </AppLayout>
</template>
