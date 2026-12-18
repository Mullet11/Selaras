<script setup lang="ts">
import ConfirmButton from '@/components/ConfirmButton.vue';
import DataTable from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SearchInput from '@/components/SearchInput.vue';
import StockBadge from '@/components/StockBadge.vue';
import { Button } from '@/components/ui/button';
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
    { key: 'min_stock', label: 'Batas min.', align: 'right' },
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
        <PageHeader title="Produk">
            <Button v-if="canManage" size="header" as-child>
                <Link :href="route('products.create')"><Plus aria-hidden="true" /> Tambah produk</Link>
            </Button>
        </PageHeader>

        <div class="flex flex-col gap-3 rounded-lg border border-line bg-surface p-4 sm:flex-row sm:items-center">
            <SearchInput id="q" v-model="q" label="Cari produk" placeholder="Cari SKU atau nama produk…" class="sm:w-80" @input="debouncedSearch" />
            <div class="sm:w-48">
                <label for="category" class="sr-only">Kategori</label>
                <select
                    id="category"
                    v-model="category"
                    class="h-[42px] w-full rounded-md border border-input bg-surface px-3 text-base text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    @change="applyFilters"
                >
                    <option value="">Semua kategori</option>
                    <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
                </select>
            </div>
            <p v-if="products.data.length > 0" class="text-sm text-ink-muted sm:ml-auto">
                Menampilkan {{ products.meta.from }}–{{ products.meta.to }} dari {{ products.meta.total }} produk
            </p>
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

        <div v-else>
            <DataTable
                :columns="columns"
                :rows="products.data as unknown as Record<string, unknown>[]"
                row-key="id"
                caption="Daftar produk"
                :col-class="{ sku: 'whitespace-nowrap text-ink-muted', name: 'font-semibold', category: 'text-ink-muted', price: 'whitespace-nowrap' }"
            >
                <template #cell-price="{ row }">{{ formatRupiah(row.price as number) }}</template>
                <template #cell-quantity="{ row }">
                    <StockBadge :quantity="(row.quantity as number) ?? 0" :min-stock="row.min_stock as number" show-qty />
                </template>
                <template #cell-min_stock="{ row }">{{ formatNumber(row.min_stock as number) }}</template>
                <template #cell-actions="{ row }">
                    <span class="inline-flex flex-col items-end gap-1">
                        <Button variant="text" size="inline" as-child>
                            <Link :href="route('products.edit', { product: row.id as number })">Ubah</Link>
                        </Button>
                        <ConfirmButton
                            v-if="canArchive"
                            label="Arsipkan"
                            variant="text-muted"
                            size="inline"
                            :title="`Arsipkan ${row.name}?`"
                            description="Produk tidak tampil lagi di daftar dan tidak bisa dipesan. Riwayat stok dan pesanannya tetap tersimpan."
                            confirm-label="Arsipkan produk"
                            :processing="archiveForm.processing"
                            @confirm="(done) => archive(row as unknown as Product, done)"
                        />
                    </span>
                </template>
            </DataTable>
            <Pagination :links="products.meta.links" />
        </div>
    </AppLayout>
</template>
