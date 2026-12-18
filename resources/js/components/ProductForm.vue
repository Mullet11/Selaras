<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import ProductImage from '@/components/ProductImage.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { shortMarketplaceName } from '@/composables/useMarketplace';
import type { MarketplaceOption, ProductFormData } from '@/types';
import type { InertiaForm } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { ImagePlus, LoaderCircle, Trash2, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

/**
 * Form produk untuk halaman Tambah dan Ubah (design.md §8.3), bergaya panel samping Figma:
 * judul 20px + tombol tutup, Harga & Batas minimum berdampingan, centang toko, kotak info stok.
 * `initial_stock` hanya ada saat produk baru; setelah itu stok diubah lewat Stok Pusat.
 */

const props = defineProps<{
    title: string;
    form: InertiaForm<ProductFormData>;
    categories: string[];
    marketplaces: MarketplaceOption[];
    isNew: boolean;
    currentStock?: number | null;
    /** Foto yang sudah tersimpan (hanya saat ubah). */
    currentImageUrl?: string | null;
}>();

defineEmits<{ submit: [] }>();

// Foto opsional: pratinjau lokal sebelum disimpan. Validasi akhir tetap di server.
const MAX_BYTES = 2 * 1024 * 1024;
const ACCEPT = ['image/jpeg', 'image/png', 'image/webp'];
const fileInput = ref<HTMLInputElement | null>(null);
const previewUrl = ref<string | null>(null);
const localError = ref<string | null>(null);
const dragging = ref(false);

const shownImage = computed(() => previewUrl.value ?? (props.form.remove_image ? null : (props.currentImageUrl ?? null)));
const imageError = computed(() => localError.value ?? props.form.errors.image ?? null);

function setPreview(file: File | null) {
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value);
    previewUrl.value = file ? URL.createObjectURL(file) : null;
}

function pickFile(file: File | undefined | null) {
    localError.value = null;
    if (!file) return;
    if (!ACCEPT.includes(file.type)) {
        localError.value = 'Foto harus berformat JPG, PNG, atau WebP.';
        return;
    }
    if (file.size > MAX_BYTES) {
        localError.value = 'Ukuran foto maksimal 2 MB.';
        return;
    }
    // eslint-disable-next-line vue/no-mutating-props -- form adalah objek useForm milik halaman induk
    props.form.image = file;
    // eslint-disable-next-line vue/no-mutating-props
    if (!props.isNew) props.form.remove_image = false;
    setPreview(file);
}

function onChange(event: Event) {
    const input = event.target as HTMLInputElement;
    pickFile(input.files?.[0]);
    input.value = '';
}

function onDrop(event: DragEvent) {
    dragging.value = false;
    pickFile(event.dataTransfer?.files?.[0]);
}

function removeImage() {
    localError.value = null;
    // eslint-disable-next-line vue/no-mutating-props
    props.form.image = null;
    // eslint-disable-next-line vue/no-mutating-props
    if (!props.isNew && props.currentImageUrl) props.form.remove_image = true;
    setPreview(null);
}

onBeforeUnmount(() => setPreview(null));
</script>

<template>
    <form class="grid w-full gap-4 rounded-lg border border-line bg-surface p-[25px]" novalidate @submit.prevent="$emit('submit')">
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

        <div class="grid gap-2">
            <span id="image-label" class="text-[13px] font-semibold text-ink">Foto produk <span class="font-normal text-ink-muted">(opsional)</span></span>
            <div class="flex items-start gap-4">
                <ProductImage :src="shownImage" :name="form.name || 'Produk baru'" :category="form.category" size="md" />
                <div class="grid min-w-0 flex-1 gap-2">
                    <button
                        type="button"
                        class="flex min-h-16 w-full flex-col items-center justify-center gap-1 rounded-md border border-dashed px-3 py-2 text-center text-sm text-ink-muted transition-colors hover:border-daun-700 hover:text-daun-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                        :class="dragging ? 'border-daun-700 bg-daun-50 text-daun-700' : 'border-line-strong'"
                        aria-labelledby="image-label"
                        aria-describedby="image-help"
                        @click="fileInput?.click()"
                        @dragover.prevent="dragging = true"
                        @dragleave.prevent="dragging = false"
                        @drop.prevent="onDrop"
                    >
                        <ImagePlus class="size-5" aria-hidden="true" />
                        <span><strong class="font-semibold">{{ shownImage ? 'Ganti foto' : 'Pilih foto' }}</strong> atau seret ke sini</span>
                    </button>
                    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" tabindex="-1" aria-hidden="true" @change="onChange" />
                    <p id="image-help" class="text-xs text-ink-muted">JPG, PNG, atau WebP, maks 2 MB.</p>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <Button v-if="shownImage" type="button" variant="text-danger" size="inline" @click="removeImage">
                            <Trash2 aria-hidden="true" /> Hapus foto
                        </Button>
                        <p v-else class="text-xs font-medium text-[#7A4B00]">Produk ini belum punya foto.</p>
                    </div>
                    <p v-if="imageError" class="text-sm font-medium text-status-habis-fg" role="alert">{{ imageError }}</p>
                </div>
            </div>
        </div>

        <FormField id="sku" label="SKU" required :error="form.errors.sku" hint="Unik. Huruf besar, angka, dan tanda -, contoh HJB-011." v-slot="{ describedBy, invalid }">
            <Input id="sku" v-model="form.sku" class="uppercase" maxlength="30" autocomplete="off" placeholder="HJB-011" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>

        <FormField id="name" label="Nama produk" required :error="form.errors.name" v-slot="{ describedBy, invalid }">
            <Input id="name" v-model="form.name" maxlength="255" placeholder="Contoh: Pashmina Ceruty Babydoll" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>

        <FormField id="category" label="Kategori" required :error="form.errors.category" hint="Pilih dari daftar atau ketik kategori baru." v-slot="{ describedBy, invalid }">
            <Input id="category" v-model="form.category" list="category-options" maxlength="50" :aria-describedby="describedBy" :aria-invalid="invalid" />
            <datalist id="category-options">
                <option v-for="c in categories" :key="c" :value="c" />
            </datalist>
        </FormField>

        <div class="grid grid-cols-2 gap-3">
            <FormField id="price" label="Harga (Rp)" required :error="form.errors.price" v-slot="{ describedBy, invalid }">
                <Input id="price" v-model="form.price" type="number" min="0" step="1" inputmode="numeric" placeholder="45000" :aria-describedby="describedBy" :aria-invalid="invalid" />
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
