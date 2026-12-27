<script setup lang="ts">
/**
 * Rentang tanggal (dari–sampai) untuk filter. Nilai format YYYY-MM-DD.
 * `compact`: dua input sejajar dipisah "—", label hanya untuk pembaca layar (Figma).
 */
defineProps<{ compact?: boolean }>();
const from = defineModel<string>('from', { default: '' });
const to = defineModel<string>('to', { default: '' });
defineEmits<{ change: [] }>();

const inputClass =
    'h-[42px] w-full rounded-md border border-input bg-surface px-3 text-base text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring';
</script>

<template>
    <fieldset class="flex min-w-0 gap-2" :class="compact ? 'items-center' : ''">
        <legend class="sr-only">Rentang tanggal</legend>
        <div class="min-w-0 flex-1">
            <label for="filter-from" :class="compact ? 'sr-only' : 'mb-1.5 block text-[13px] font-semibold text-ink'">Dari</label>
            <input id="filter-from" v-model="from" type="date" :max="to || undefined" :class="inputClass" @change="$emit('change')" />
        </div>
        <span v-if="compact" class="text-ink-muted" aria-hidden="true">—</span>
        <div class="min-w-0 flex-1">
            <label for="filter-to" :class="compact ? 'sr-only' : 'mb-1.5 block text-[13px] font-semibold text-ink'">Sampai</label>
            <input id="filter-to" v-model="to" type="date" :min="from || undefined" :class="inputClass" @change="$emit('change')" />
        </div>
    </fieldset>
</template>
