<script setup lang="ts">
import { Droplet, Gem, ImageOff, Shirt, Sparkles } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

/**
 * Foto produk (kotak, object-cover). Bila belum ada foto (atau gagal dimuat), tampil placeholder
 * abu-abu dengan ikon sesuai kategori; ukuran md/lg menambah teks "Belum ada foto".
 */
const props = withDefaults(
    defineProps<{
        src?: string | null;
        name: string;
        category?: string | null;
        size?: 'sm' | 'md' | 'lg';
    }>(),
    { src: null, category: null, size: 'sm' },
);

const failed = ref(false);
watch(
    () => props.src,
    () => (failed.value = false),
);

const showImage = computed(() => !!props.src && !failed.value);

const sizeClass = computed(
    () =>
        ({
            sm: 'size-10 rounded-md',
            md: 'size-16 rounded-lg',
            lg: 'size-40 rounded-[10px]',
        })[props.size],
);

const iconClass = computed(() => ({ sm: 'size-5', md: 'size-6', lg: 'size-10' })[props.size]);

const icon = computed(() => {
    switch ((props.category ?? '').toLowerCase()) {
        case 'hijab':
        case 'pakaian':
            return Shirt;
        case 'aksesoris':
            return Gem;
        case 'skincare':
            return Droplet;
        case 'makeup':
            return Sparkles;
        default:
            return ImageOff;
    }
});
</script>

<template>
    <img
        v-if="showImage"
        :src="src!"
        :alt="name"
        loading="lazy"
        decoding="async"
        class="shrink-0 border border-line bg-canvas object-cover"
        :class="sizeClass"
        @error="failed = true"
    />
    <span
        v-else
        role="img"
        :aria-label="`${name}: belum ada foto`"
        class="inline-flex shrink-0 flex-col items-center justify-center gap-1 bg-canvas text-ink-muted"
        :class="sizeClass"
    >
        <component :is="icon" :class="iconClass" aria-hidden="true" />
        <span v-if="size !== 'sm'" class="px-1 text-center text-[11px] leading-tight" :class="size === 'lg' ? 'text-sm' : ''" aria-hidden="true">Belum ada foto</span>
    </span>
</template>
