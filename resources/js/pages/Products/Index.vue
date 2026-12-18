<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import ProductListing from '@/components/ProductListing.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, Paginated, Product, SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    products: Paginated<Product>;
    categories: string[];
    marketplaces: MarketplaceOption[];
    filters: { q: string; category: string };
    canArchive: boolean;
}>();

const page = usePage<SharedData>();
const canManage = computed(() => !!page.props.auth.can?.manageProducts);
</script>

<template>
    <Head title="Produk" />

    <AppLayout :breadcrumbs="[{ title: 'Produk', href: '/products' }]">
        <PageHeader title="Produk">
            <Button v-if="canManage" size="header" as-child>
                <Link :href="route('products.create')"><Plus aria-hidden="true" /> Tambah produk</Link>
            </Button>
        </PageHeader>

        <ProductListing :products="products" :categories="categories" :marketplaces="marketplaces" :filters="filters" :can-archive="canArchive" />
    </AppLayout>
</template>
