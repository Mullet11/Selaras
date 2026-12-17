<script setup lang="ts">
import ProductForm from '@/components/ProductForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, ProductFormData } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    categories: string[];
    marketplaces: MarketplaceOption[];
}>();

const form = useForm<ProductFormData>({
    sku: '',
    name: '',
    category: '',
    price: '',
    min_stock: 5,
    initial_stock: 0,
    marketplaces: props.marketplaces.map((m) => m.id), // default: tayang di semua toko
});

function submit() {
    form.post(route('products.store'));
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
        <h1 class="mb-4 text-xl font-bold text-ink">Tambah produk</h1>
        <ProductForm :form="form" :categories="categories" :marketplaces="marketplaces" is-new @submit="submit" />
    </AppLayout>
</template>
