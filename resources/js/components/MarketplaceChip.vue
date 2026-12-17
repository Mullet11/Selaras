<script setup lang="ts">
import { marketplaceStyle, shortMarketplaceName } from '@/composables/useMarketplace';
import { computed } from 'vue';

/** Inisial berwarna + nama toko + keterangan "simulasi" (design.md §6.7). */
const props = withDefaults(defineProps<{ code: string; name: string; showName?: boolean }>(), { showName: true });

const style = computed(() => marketplaceStyle(props.code));
</script>

<template>
    <span class="inline-flex items-center gap-2">
        <span
            class="inline-flex size-6 shrink-0 items-center justify-center rounded text-xs font-semibold text-white"
            :class="style.bg"
            :aria-hidden="showName ? 'true' : undefined"
            :aria-label="showName ? undefined : name"
            :title="showName ? undefined : name"
        >
            {{ style.initial }}
        </span>
        <span v-if="showName" class="leading-tight">
            <span class="block font-semibold text-ink">{{ shortMarketplaceName(name) }}</span>
            <span class="block text-xs text-ink-muted">simulasi</span>
        </span>
    </span>
</template>
