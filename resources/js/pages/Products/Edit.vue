<script setup lang="ts">
import ProductForm from '@/components/ProductForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, Product, ProductFormData } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    product: Product;
    categories: string[];
    marketplaces: MarketplaceOption[];
}>();

// Tanpa field stok: stok hanya berubah lewat Stok Pusat atau pesanan
const form = useForm<ProductFormData>({
    sku: props.product.sku,
    name: props.product.name,
    category: props.product.category,
    price: props.product.price,
    min_stock: props.product.min_stock,
    marketplaces: props.product.listed_marketplace_ids ?? [],
});

function submit() {
    form.put(route('products.update', { product: props.product.id }));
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
        <h1 class="mb-4 text-xl font-bold text-ink">Ubah produk</h1>
        <ProductForm
            :form="form"
            :categories="categories"
            :marketplaces="marketplaces"
            :is-new="false"
            :current-stock="product.quantity"
            @submit="submit"
        />
    </AppLayout>
</template>
