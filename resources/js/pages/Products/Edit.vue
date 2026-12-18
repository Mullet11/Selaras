<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import ProductForm from '@/components/ProductForm.vue';
import ProductListing from '@/components/ProductListing.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, Paginated, Product, ProductFormData } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    product: Product;
    products: Paginated<Product>;
    categories: string[];
    marketplaces: MarketplaceOption[];
    filters: { q: string; category: string; foto?: string };
    canArchive: boolean;
}>();

// Tanpa field stok: stok hanya berubah lewat Stok Pusat atau pesanan
const form = useForm<ProductFormData>({
    sku: props.product.sku,
    name: props.product.name,
    category: props.product.category,
    price: props.product.price,
    min_stock: props.product.min_stock,
    marketplaces: props.product.listed_marketplace_ids ?? [],
    image: null,
    remove_image: false,
    _method: 'put',
});

function submit() {
    // File tidak bisa dikirim lewat PUT: kirim POST multipart dengan _method=put (method spoofing Laravel)
    form.post(route('products.update', { product: props.product.id }), { forceFormData: true });
}
</script>

<template>
    <Head :title="`Ubah ${product.name}`" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Produk', href: '/products' },
            { title: 'Ubah produk', href: '#' },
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
                :active-id="product.id"
                compact
            />
            <ProductForm
                class="order-1 xl:sticky xl:top-6 xl:order-2"
                title="Ubah produk"
                :form="form"
                :categories="categories"
                :marketplaces="marketplaces"
                :is-new="false"
                :current-stock="product.quantity"
                :current-image-url="product.image_url"
                @submit="submit"
            />
        </div>
    </AppLayout>
</template>
