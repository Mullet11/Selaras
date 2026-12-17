<script setup lang="ts">
import { Inbox } from 'lucide-vue-next';
import type { Component } from 'vue';

/** Tampilan saat data kosong: ikon, judul, keterangan, dan (opsional) tombol aksi lewat slot. */
withDefaults(
    defineProps<{
        title: string;
        description?: string;
        icon?: Component;
    }>(),
    { icon: () => Inbox },
);
</script>

<template>
    <div class="flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-line bg-surface px-6 py-12 text-center">
        <component :is="icon" class="size-10 text-ink-muted" aria-hidden="true" />
        <h2 class="text-lg font-semibold text-ink">{{ title }}</h2>
        <p v-if="description" class="max-w-prose text-sm text-ink-muted">{{ description }}</p>
        <div v-if="$slots.default" class="mt-2">
            <slot />
        </div>
    </div>
</template>
