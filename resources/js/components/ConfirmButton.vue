<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import { Button } from '@/components/ui/button';
import { LoaderCircle } from 'lucide-vue-next';
import { ref } from 'vue';

/**
 * Tombol yang meminta konfirmasi lewat Modal sebelum aksi berisiko (design.md §6.7).
 * Emit `confirm` dengan fungsi `done` untuk menutup modal setelah aksi selesai.
 */
withDefaults(
    defineProps<{
        label: string;
        /** Nama aksi lengkap untuk pembaca layar bila label tombol terlalu umum, mis. "Nonaktifkan Staf Demo". */
        ariaLabel?: string;
        title: string;
        description: string;
        confirmLabel: string;
        processing?: boolean;
        size?: 'default' | 'sm' | 'inline';
        variant?: 'outline' | 'text' | 'text-muted' | 'text-danger';
    }>(),
    { processing: false, size: 'sm', variant: 'outline' },
);

const emit = defineEmits<{ confirm: [done: () => void] }>();

const open = ref(false);

function confirm() {
    emit('confirm', () => (open.value = false));
}
</script>

<template>
    <Button type="button" :variant="variant" :size="size" :aria-label="ariaLabel" @click="open = true">{{ label }}</Button>

    <Modal v-model:open="open" :title="title" :description="description">
        <template #footer>
            <Button type="button" variant="outline" @click="open = false">Batal</Button>
            <Button type="button" variant="destructive" :disabled="processing" @click="confirm">
                <LoaderCircle v-if="processing" class="animate-spin" aria-hidden="true" />
                {{ processing ? 'Memproses…' : confirmLabel }}
            </Button>
        </template>
    </Modal>
</template>
