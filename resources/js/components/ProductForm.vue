<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { shortMarketplaceName } from '@/composables/useMarketplace';
import type { MarketplaceOption, ProductFormData } from '@/types';
import type { InertiaForm } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

/**
 * Form produk untuk halaman Tambah dan Ubah (design.md §8.3).
 * `initial_stock` hanya ada saat produk baru; setelah itu stok diubah lewat Stok Pusat.
 */

defineProps<{
    form: InertiaForm<ProductFormData>;
    categories: string[];
    marketplaces: MarketplaceOption[];
    isNew: boolean;
    currentStock?: number | null;
}>();

defineEmits<{ submit: [] }>();
</script>

<template>
    <form class="grid max-w-2xl gap-5 rounded-lg border border-line bg-surface p-4 lg:p-6" novalidate @submit.prevent="$emit('submit')">
        <FormField id="sku" label="SKU" required :error="form.errors.sku" hint="Unik. Huruf besar, angka, dan tanda -, contoh SBK-051." v-slot="{ describedBy, invalid }">
            <Input id="sku" v-model="form.sku" class="h-10 uppercase" maxlength="30" autocomplete="off" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>

        <FormField id="name" label="Nama produk" required :error="form.errors.name" v-slot="{ describedBy, invalid }">
            <Input id="name" v-model="form.name" class="h-10" maxlength="255" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>

        <FormField id="category" label="Kategori" required :error="form.errors.category" hint="Pilih dari daftar atau ketik kategori baru." v-slot="{ describedBy, invalid }">
            <Input id="category" v-model="form.category" class="h-10" list="category-options" maxlength="50" :aria-describedby="describedBy" :aria-invalid="invalid" />
            <datalist id="category-options">
                <option v-for="c in categories" :key="c" :value="c" />
            </datalist>
        </FormField>

        <div class="grid gap-5 sm:grid-cols-2">
            <FormField id="price" label="Harga jual (Rp)" required :error="form.errors.price" v-slot="{ describedBy, invalid }">
                <Input id="price" v-model="form.price" type="number" min="0" step="1" inputmode="numeric" class="h-10" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </FormField>

            <FormField id="min_stock" label="Batas minimum" required :error="form.errors.min_stock" hint='Stok di bawah ini ditandai "Menipis".' v-slot="{ describedBy, invalid }">
                <Input id="min_stock" v-model="form.min_stock" type="number" min="0" step="1" inputmode="numeric" class="h-10" :aria-describedby="describedBy" :aria-invalid="invalid" />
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
            <Input id="initial_stock" v-model="form.initial_stock" type="number" min="0" step="1" inputmode="numeric" class="h-10 sm:w-48" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>

        <div v-else class="rounded-md bg-canvas p-3 text-sm text-ink">
            Stok sekarang: <strong class="tabular-nums">{{ currentStock ?? 0 }}</strong>. Stok tidak bisa diubah di sini, gunakan menu
            <Link :href="route('stock.index')" class="font-semibold text-daun-700 underline">Stok Pusat</Link> agar tercatat di audit log.
        </div>

        <fieldset>
            <legend class="mb-2 text-sm font-semibold text-ink">Tampil di toko</legend>
            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:gap-5">
                <label v-for="m in marketplaces" :key="m.id" class="inline-flex min-h-11 items-center gap-2 text-sm">
                    <input v-model="form.marketplaces" type="checkbox" :value="m.id" class="size-4 rounded border-line-strong accent-daun-700" />
                    {{ shortMarketplaceName(m.name) }} <span class="text-ink-muted">(simulasi)</span>
                </label>
            </div>
            <p v-if="form.errors.marketplaces" class="mt-1 text-sm font-medium text-status-habis-fg">{{ form.errors.marketplaces }}</p>
        </fieldset>

        <div class="flex justify-end gap-2">
            <Button variant="outline" as-child><Link :href="route('products.index')">Batal</Link></Button>
            <Button type="submit" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                {{ form.processing ? 'Menyimpan…' : 'Simpan produk' }}
            </Button>
        </div>
    </form>
</template>
