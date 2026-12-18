<script setup lang="ts">
import { marketplaceStyle, shortMarketplaceName } from '@/composables/useMarketplace';
import { computed } from 'vue';

/** Avatar bulat 24px berisi inisial toko simulasi (Figma), opsional dengan nama toko. */
const props = withDefaults(defineProps<{ code: string; name: string; showName?: boolean }>(), { showName: true });

const style = computed(() => marketplaceStyle(props.code));
</script>

<template>
    <span class="inline-flex items-center gap-2">
        <span
            class="inline-flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white"
            :class="style.bg"
            :role="showName ? undefined : 'img'"
            :aria-hidden="showName ? 'true' : undefined"
            :aria-label="showName ? undefined : name"
            :title="showName ? undefined : name"
        >
            {{ style.initial }}
        </span>
        <span v-if="showName" class="font-semibold text-ink">{{ shortMarketplaceName(name) }}</span>
    </span>
</template>
