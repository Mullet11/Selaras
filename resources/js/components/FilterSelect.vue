<script setup lang="ts">
/** Select berlabel untuk baris filter (dipakai di Pesanan dan Audit log). */
/** `hideLabel`: label hanya untuk pembaca layar (filter ringkas di header, Figma). */
defineProps<{ id: string; label: string; options: { value: string | number; label: string }[]; placeholder: string; hideLabel?: boolean }>();
const model = defineModel<string | number>({ default: '' });
defineEmits<{ change: [] }>();
</script>

<template>
    <div>
        <label :for="id" :class="hideLabel ? 'sr-only' : 'mb-1.5 block text-[13px] font-semibold text-ink'">{{ label }}</label>
        <select
            :id="id"
            v-model="model"
            class="h-[42px] w-full rounded-md border border-input bg-surface px-3 text-base text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            @change="$emit('change')"
        >
            <option value="">{{ placeholder }}</option>
            <option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
    </div>
</template>
