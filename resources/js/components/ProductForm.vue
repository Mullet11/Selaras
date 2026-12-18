<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { shortMarketplaceName } from '@/composables/useMarketplace';
import type { MarketplaceOption, ProductFormData } from '@/types';
import type { InertiaForm } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { LoaderCircle, X } from 'lucide-vue-next';

/**
 * Form produk untuk halaman Tambah dan Ubah (design.md §8.3), bergaya panel samping Figma:
 * judul 20px + tombol tutup, Harga & Batas minimum berdampingan, centang toko, kotak info stok.
 * `initial_stock` hanya ada saat produk baru; setelah itu stok diubah lewat Stok Pusat.
 */

defineProps<{
    title: string;
    form: InertiaForm<ProductFormData>;
    categories: string[];
    marketplaces: MarketplaceOption[];
    isNew: boolean;
    currentStock?: number | null;
}>();

defineEmits<{ submit: [] }>();
</script>

<template>
    <form class="grid w-full max-w-[480px] gap-4 rounded-lg border border-line bg-surface p-[25px]" novalidate @submit.prevent="$emit('submit')">
        <div class="flex items-center justify-between gap-3 border-b border-line pb-4">
            <h1 class="text-lg font-bold leading-[26px] text-ink">{{ title }}</h1>
            <Link
                :href="route('products.index')"
                class="inline-flex size-8 items-center justify-center rounded-md text-ink-muted hover:bg-canvas hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                aria-label="Tutup, kembali ke daftar produk"
            >
                <X class="size-5" aria-hidden="true" />
            </Link>
        </div>

        <FormField id="sku" label="SKU" required :error="form.errors.sku" hint="Unik. Huruf besar, angka, dan tanda -, contoh SBK-051." v-slot="{ describedBy, invalid }">
            <Input id="sku" v-model="form.sku" class="uppercase" maxlength="30" autocomplete="off" placeholder="KRN-0051" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>

        <FormField id="name" label="Nama produk" required :error="form.errors.name" v-slot="{ describedBy, invalid }">
            <Input id="name" v-model="form.name" maxlength="255" placeholder="Contoh: Kopi Kapal Api 165 g" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>

        <FormField id="category" label="Kategori" required :error="form.errors.category" hint="Pilih dari daftar atau ketik kategori baru." v-slot="{ describedBy, invalid }">
            <Input id="category" v-model="form.category" list="category-options" maxlength="50" :aria-describedby="describedBy" :aria-invalid="invalid" />
            <datalist id="category-options">
                <option v-for="c in categories" :key="c" :value="c" />
            </datalist>
        </FormField>

        <div class="grid gap-4 sm:grid-cols-2 sm:gap-3">
            <FormField id="price" label="Harga (Rp)" required :error="form.errors.price" v-slot="{ describedBy, invalid }">
                <Input id="price" v-model="form.price" type="number" min="0" step="1" inputmode="numeric" placeholder="15500" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </FormField>

            <FormField id="min_stock" label="Batas minimum" required :error="form.errors.min_stock" hint='Di bawah ini ditandai "Menipis".' v-slot="{ describedBy, invalid }">
                <Input id="min_stock" v-model="form.min_stock" type="number" min="0" step="1" inputmode="numeric" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </FormField>
        </div>

        <FormField
            v-if="isNew"
            id="initial_stock"
            label="Stok awal"
            required
            :error="form.errors.initial_stock"
            hint="Hanya saat produk baru. Setelahnya ubah lewat Stok Pusat."
            v-slot="{ describedBy, invalid }"
        >
            <Input id="initial_stock" v-model="form.initial_stock" type="number" min="0" step="1" inputmode="numeric" class="sm:w-40" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>

        <fieldset>
            <legend class="mb-2 text-[13px] font-semibold text-ink">Tayang di marketplace</legend>
            <div class="flex flex-col gap-1">
                <label v-for="m in marketplaces" :key="m.id" class="inline-flex min-h-8 items-center gap-2 text-base text-ink">
                    <input v-model="form.marketplaces" type="checkbox" :value="m.id" class="size-[18px] rounded border-line-strong accent-daun-700" />
                    {{ shortMarketplaceName(m.name) }}
                </label>
            </div>
            <p v-if="form.errors.marketplaces" class="mt-1 text-sm font-medium text-status-habis-fg">{{ form.errors.marketplaces }}</p>
        </fieldset>

        <p class="rounded-md bg-daun-50 px-3 py-3 text-sm text-daun-700">
            <template v-if="!isNew">Stok sekarang: <strong class="tabular-nums">{{ currentStock ?? 0 }}</strong>. </template>
            Stok diatur dari halaman
            <Link :href="route('stock.index')" class="font-semibold underline">Stok Pusat</Link><template v-if="!isNew"> agar tercatat di audit log</template>.
        </p>

        <div class="flex justify-end gap-2">
            <Button variant="outline" size="header" as-child><Link :href="route('products.index')">Batal</Link></Button>
            <Button type="submit" size="header" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                {{ form.processing ? 'Menyimpan…' : 'Simpan' }}
            </Button>
        </div>
    </form>
</template>
