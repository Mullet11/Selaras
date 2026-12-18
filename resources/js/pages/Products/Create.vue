<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import ProductForm from '@/components/ProductForm.vue';
import ProductListing from '@/components/ProductListing.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, Paginated, Product, ProductFormData } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    products: Paginated<Product>;
    categories: string[];
    marketplaces: MarketplaceOption[];
    filters: { q: string; category: string; foto?: string };
    canArchive: boolean;
}>();

const form = useForm<ProductFormData>({
    sku: '',
    name: '',
    category: '',
    price: '',
    min_stock: 5,
    initial_stock: 0,
    marketplaces: props.marketplaces.map((m) => m.id), // default: tayang di semua toko
    image: null,
});

function submit() {
    // multipart agar foto (opsional) ikut terkirim
    form.post(route('products.store'), { forceFormData: true });
}
</script>

<template>
    <Head title="Tambah produk" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Produk', href: '/products' },
            { title: 'Tambah produk', href: '/products/create' },
        ]"
    >
        <PageHeader title="Produk" />

        <!-- Desain Figma: daftar produk di kiri, form sebagai panel di kanan -->
        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22.5rem]">
            <ProductListing
                class="order-2 xl:order-1"
                :products="products"
                :categories="categories"
                :marketplaces="marketplaces"
                :filters="filters"
                :can-archive="canArchive"
                compact
            />
            <ProductForm class="order-1 xl:sticky xl:top-6 xl:order-2" title="Tambah produk" :form="form" :categories="categories" :marketplaces="marketplaces" is-new @submit="submit" />
        </div>
    </AppLayout>
</template>
