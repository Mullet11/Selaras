<script setup lang="ts">
import { Search } from 'lucide-vue-next';

/** Kotak cari dengan ikon kaca pembesar di kiri (Figma). Label tetap ada untuk pembaca layar. */
defineProps<{ id: string; label: string; placeholder?: string }>();
const model = defineModel<string>({ default: '' });
defineEmits<{ input: [] }>();
</script>

<template>
    <div class="relative">
        <label :for="id" class="sr-only">{{ label }}</label>
        <Search class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-ink-muted" aria-hidden="true" />
        <input
            :id="id"
            v-model="model"
            type="search"
            :placeholder="placeholder"
            class="h-[42px] w-full rounded-md border border-input bg-surface pl-10 pr-3 text-base text-ink placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            @input="$emit('input')"
        />
    </div>
</template>
