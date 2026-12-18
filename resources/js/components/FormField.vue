<script setup lang="ts">
import { Label } from '@/components/ui/label';

/**
 * Pembungkus satu isian form: label, input (slot), teks bantuan, dan pesan error.
 * Slot menerima `describedBy` untuk dipasang ke input sebagai aria-describedby.
 *
 * Contoh:
 * <FormField id="qty" label="Jumlah" :error="form.errors.qty" v-slot="{ describedBy, invalid }">
 *   <Input id="qty" v-model="form.qty" :aria-describedby="describedBy" :aria-invalid="invalid" />
 * </FormField>
 */
const props = defineProps<{
    id: string;
    label: string;
    error?: string;
    hint?: string;
    required?: boolean;
}>();

const hintId = `${props.id}-hint`;
const errorId = `${props.id}-error`;
</script>

<template>
    <div class="grid gap-1.5">
        <Label :for="id" class="text-[13px] font-semibold leading-[18px] text-ink">
            {{ label }}
            <span v-if="required" class="text-status-habis-fg" aria-hidden="true">*</span>
        </Label>

        <slot
            :described-by="[hint ? hintId : null, error ? errorId : null].filter(Boolean).join(' ') || undefined"
            :invalid="error ? true : undefined"
        />

        <p v-if="hint && !error" :id="hintId" class="text-sm text-ink-muted">{{ hint }}</p>
        <p v-if="error" :id="errorId" class="text-sm font-medium text-status-habis-fg">{{ error }}</p>
    </div>
</template>
