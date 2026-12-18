<script setup lang="ts">
/**
 * Kartu/panel (Figma): putih, border #D3D9E0, radius 10px, padding 25px, tanpa bayangan.
 * `title` → h2 20px bold; slot `action` untuk tautan/tombol di kanan judul.
 * `flush` → tanpa padding (untuk tabel di dalam kartu).
 */
withDefaults(defineProps<{ title?: string; titleId?: string; flush?: boolean; as?: string }>(), { as: 'section' });
</script>

<template>
    <component :is="as" class="rounded-lg border border-line bg-surface" :class="flush ? '' : 'p-[25px]'" :aria-labelledby="title && titleId ? titleId : undefined">
        <div v-if="title || $slots.action" class="mb-4 flex flex-wrap items-center justify-between gap-3" :class="flush ? 'px-[25px] pt-[25px]' : ''">
            <h2 v-if="title" :id="titleId" class="text-lg font-bold leading-[26px] text-ink">{{ title }}</h2>
            <slot name="action" />
        </div>
        <slot />
    </component>
</template>
