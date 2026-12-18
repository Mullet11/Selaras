<script setup lang="ts">
import ConfirmButton from '@/components/ConfirmButton.vue';
import DataTable from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import ProductImage from '@/components/ProductImage.vue';
import SearchInput from '@/components/SearchInput.vue';
import StockBadge from '@/components/StockBadge.vue';
import { Button } from '@/components/ui/button';
import { formatNumber, formatRupiah } from '@/composables/useFormat';
import { marketplaceStyle, shortMarketplaceName } from '@/composables/useMarketplace';
import type { MarketplaceOption, Paginated, Product, SharedData, TableColumn } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { Package, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

/**
 * Daftar produk (filter + tabel + halaman). Dipakai halaman Produk, dan juga halaman Tambah/Ubah
 * agar form tampil sebagai panel di samping daftar (desain Figma).
 * `compact`: kolom Kategori disembunyikan karena tempatnya sempit.
 * `activeId`: baris produk yang sedang diubah disorot.
 */
const props = defineProps<{
    products: Paginated<Product>;
    categories: string[];
    marketplaces: MarketplaceOption[];
    filters: { q: string; category: string; foto?: string };
    canArchive: boolean;
    compact?: boolean;
    activeId?: number;
}>();

const page = usePage<SharedData>();
const canManage = computed(() => !!page.props.auth.can?.manageProducts);

// Pencarian & filter disimpan di query string agar bisa dibagikan dan tetap saat dimuat ulang
const q = ref(props.filters.q);
const category = ref(props.filters.category);
const foto = ref(props.filters.foto ?? '');

function applyFilters() {
    router.get(
        route('products.index'),
        { q: q.value || undefined, category: category.value || undefined, foto: foto.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
const debouncedSearch = useDebounceFn(applyFilters, 350);

function resetFilters() {
    q.value = '';
    category.value = '';
    foto.value = '';
    applyFilters();
}

function clearFotoFilter() {
    foto.value = '';
    applyFilters();
}

const hasFilters = computed(() => !!(props.filters.q || props.filters.category || props.filters.foto));

const columns = computed<TableColumn[]>(() => [
    { key: 'sku', label: 'SKU' },
    { key: 'name', label: 'Nama' },
    ...(props.compact ? [] : [{ key: 'category', label: 'Kategori' }]),
    { key: 'price', label: 'Harga', align: 'right' },
    { key: 'quantity', label: 'Stok', align: 'right' },
    { key: 'min_stock', label: 'Batas min.', align: 'right' },
    { key: 'listed', label: 'Tayang di' },
    ...(canManage.value ? [{ key: 'actions', label: 'Aksi', align: 'right' as const }] : []),
]);

// Toko tempat produk tayang (urut sesuai daftar toko)
function listedStores(product: Product): MarketplaceOption[] {
    const ids = product.listed_marketplace_ids ?? [];
    return props.marketplaces.filter((m) => ids.includes(m.id));
}

const archiveForm = useForm({});
function archive(product: Product, done: () => void) {
    archiveForm.delete(route('products.destroy', { product: product.id }), { preserveScroll: true, onFinish: done });
}
</script>

<template>
    <div class="flex min-w-0 flex-col gap-6">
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
            <button
                v-if="filters.foto === 'belum'"
                type="button"
                class="inline-flex h-8 items-center gap-1 rounded-full bg-sasirangan-50 px-3 text-sm font-semibold text-[#7A4B00] hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                aria-label="Hapus filter: hanya produk tanpa foto"
                @click="clearFotoFilter"
            >
                Tanpa foto <X class="size-4" aria-hidden="true" />
            </button>
            <p v-if="products.data.length > 0" class="text-sm text-ink-muted sm:ml-auto">
                Menampilkan {{ products.meta.from }}–{{ products.meta.to }} dari {{ products.meta.total }} produk
            </p>
        </div>

        <EmptyState
            v-if="products.data.length === 0 && hasFilters"
            title="Tidak ada produk yang cocok"
            :description="
                filters.q
                    ? `Tidak ada produk yang cocok dengan '${filters.q}'.`
                    : filters.foto === 'belum' && !filters.category
                      ? 'Semua produk sudah punya foto.'
                      : 'Tidak ada produk di kategori ini.'
            "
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
                :selected-key="activeId"
            >
                <template #cell-name="{ row }">
                    <span class="flex min-w-0 items-center gap-3">
                        <ProductImage :src="(row.image_url as string) ?? null" :name="row.name as string" :category="row.category as string" size="sm" />
                        <span class="min-w-0">
                            <span class="block">{{ row.name }}</span>
                            <span
                                v-if="canManage && !row.image_url"
                                class="mt-0.5 inline-flex items-center gap-1 text-xs font-medium text-[#7A4B00]"
                            >
                                <span class="size-1.5 rounded-full bg-sasirangan-400" aria-hidden="true" />Tanpa foto
                            </span>
                        </span>
                    </span>
                </template>
                <template #cell-price="{ row }">{{ formatRupiah(row.price as number) }}</template>
                <template #cell-quantity="{ row }">
                    <StockBadge :quantity="(row.quantity as number) ?? 0" :min-stock="row.min_stock as number" show-qty />
                </template>
                <template #cell-min_stock="{ row }">{{ formatNumber(row.min_stock as number) }}</template>
                <template #cell-listed="{ row }">
                    <span v-if="listedStores(row as unknown as Product).length" class="inline-flex gap-1">
                        <span
                            v-for="m in listedStores(row as unknown as Product)"
                            :key="m.id"
                            class="inline-flex size-6 items-center justify-center rounded-full text-xs font-semibold text-white"
                            :class="marketplaceStyle(m.code).bg"
                            role="img"
                            :aria-label="shortMarketplaceName(m.name)"
                            :title="shortMarketplaceName(m.name)"
                            >{{ marketplaceStyle(m.code).initial }}</span
                        >
                    </span>
                    <span v-else class="text-sm text-ink-muted">Tidak tayang</span>
                </template>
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
    </div>
</template>
