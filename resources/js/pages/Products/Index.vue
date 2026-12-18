<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import ProductListing from '@/components/ProductListing.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, Paginated, Product, SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useSessionStorage } from '@vueuse/core';
import { ImagePlus, Plus, X } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    products: Paginated<Product>;
    categories: string[];
    marketplaces: MarketplaceOption[];
    filters: { q: string; category: string; foto?: string };
    canArchive: boolean;
    /** Jumlah produk tanpa foto (0 untuk peran yang tidak boleh mengubah produk). */
    missingPhotoCount?: number;
}>();

const page = usePage<SharedData>();
const canManage = computed(() => !!page.props.auth.can?.manageProducts);

// Pengingat upload foto. Bisa ditutup; muncul lagi di sesi browser berikutnya.
const reminderDismissed = useSessionStorage('selaras.photo-reminder-dismissed', false);
const showReminder = computed(
    () => canManage.value && !reminderDismissed.value && (props.missingPhotoCount ?? 0) > 0 && props.filters.foto !== 'belum',
);

function showWithoutPhoto() {
    router.get(route('products.index'), { foto: 'belum' }, { preserveScroll: true });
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

        <div
            v-if="showReminder"
            class="flex items-start gap-3 rounded-lg border border-sasirangan-400 bg-sasirangan-50 px-4 py-3 text-sm text-[#7A4B00]"
            role="status"
        >
            <ImagePlus class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <p class="flex-1">
                <strong class="font-semibold">{{ missingPhotoCount }} produk belum punya foto.</strong>
                Tambahkan foto agar barang mudah dikenali.
                <button type="button" class="ml-1 font-semibold underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus" @click="showWithoutPhoto">
                    Lihat produk tanpa foto
                </button>
            </p>
            <button
                type="button"
                class="inline-flex size-7 shrink-0 items-center justify-center rounded-md hover:bg-sasirangan-400/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                aria-label="Tutup pengingat foto"
                @click="reminderDismissed = true"
            >
                <X class="size-4" aria-hidden="true" />
            </button>
        </div>

        <ProductListing :products="products" :categories="categories" :marketplaces="marketplaces" :filters="filters" :can-archive="canArchive" />
    </AppLayout>
</template>
