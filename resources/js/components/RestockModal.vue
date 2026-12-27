<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatNumber } from '@/composables/useFormat';
import type { StockRow } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

/** Modal restok (design.md §8.4). Pratinjau stok baru dihitung di sini; nilai akhir tetap dari server. */
const props = defineProps<{ row: StockRow | null }>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({ qty: '' as number | string, note: '' });

// Stok saat modal dibuka. Disimpan terpisah agar angka tidak ikut berubah ketika data halaman
// diperbarui setelah simpan, selagi modal masih beranimasi menutup (defect D-03).
const baseQty = ref(0);

watch(open, (isOpen) => {
    if (isOpen) {
        baseQty.value = props.row?.quantity ?? 0;
        form.reset();
        form.clearErrors();
    }
});

const preview = computed(() => {
    const qty = Number(form.qty);
    return props.row && Number.isInteger(qty) && qty > 0 ? baseQty.value + qty : null;
});

function submit() {
    if (!props.row) return;
    form.post(route('stock.restock', { product: props.row.id }), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Modal v-model:open="open" title="Restok" :description="row ? `Tambah stok ${row.name}.` : undefined">
        <form v-if="row" id="restock-form" class="grid gap-4" novalidate @submit.prevent="submit">
            <dl class="grid grid-cols-2 gap-2 rounded-md bg-canvas p-3 text-sm">
                <dt class="text-ink-muted">Produk</dt>
                <dd class="text-right font-semibold">{{ row.name }}</dd>
                <dt class="text-ink-muted">Stok kini</dt>
                <dd class="text-right font-semibold tabular-nums">{{ formatNumber(baseQty) }}</dd>
            </dl>

            <FormField id="restock-qty" label="Tambah" required :error="form.errors.qty" v-slot="{ describedBy, invalid }">
                <Input id="restock-qty" v-model="form.qty" type="number" min="1" max="10000" step="1" inputmode="numeric" class="h-[42px]" :aria-describedby="describedBy" :aria-invalid="invalid" autofocus />
            </FormField>

            <FormField id="restock-note" label="Catatan" :error="form.errors.note" hint="Opsional, contoh: Kiriman distributor." v-slot="{ describedBy, invalid }">
                <Input id="restock-note" v-model="form.note" maxlength="255" class="h-[42px]" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </FormField>

            <p class="text-sm" aria-live="polite">
                Stok baru: <strong class="tabular-nums">{{ preview === null ? '—' : formatNumber(preview) }}</strong>
            </p>
        </form>

        <template #footer>
            <Button type="button" variant="outline" @click="open = false">Batal</Button>
            <Button type="submit" form="restock-form" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                {{ form.processing ? 'Menyimpan…' : 'Simpan restok' }}
            </Button>
        </template>
    </Modal>
</template>
