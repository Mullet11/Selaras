<script setup lang="ts">
/** Header halaman (Figma): judul 25px bold, subjudul opsional, aksi di kanan. */
defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
        <div class="min-w-0">
            <h1 class="text-[25px] font-bold leading-8 tracking-[-0.25px] text-ink">{{ title }}</h1>
            <p v-if="subtitle || $slots.subtitle" class="mt-0.5 text-sm text-ink-muted">
                <slot name="subtitle">{{ subtitle }}</slot>
            </p>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap items-center gap-3 sm:justify-end">
            <slot />
        </div>
    </header>
</template>
