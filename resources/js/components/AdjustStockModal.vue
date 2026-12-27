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

/** Modal penyesuaian stok: ubah ke nilai tertentu, wajib alasan + keterangan (design.md §8.4). */
const props = defineProps<{ row: StockRow | null; reasons: string[] }>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({ quantity: '' as number | string, reason: '', note: '' });

// Stok saat modal dibuka; tidak ikut berubah selagi modal beranimasi menutup setelah simpan (defect D-03).
const baseQty = ref(0);

watch(open, (isOpen) => {
    if (isOpen && props.row) {
        baseQty.value = props.row.quantity;
        form.defaults({ quantity: props.row.quantity, reason: '', note: '' });
        form.reset();
        form.clearErrors();
    }
});

const difference = computed(() => {
    const qty = Number(form.quantity);
    if (!props.row || form.quantity === '' || !Number.isInteger(qty) || qty < 0) return null;
    return qty - baseQty.value;
});

function submit() {
    if (!props.row) return;
    form.post(route('stock.adjust', { product: props.row.id }), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Modal v-model:open="open" title="Penyesuaian stok" :description="row ? `Ubah stok ${row.name} ke jumlah sebenarnya.` : undefined">
        <form v-if="row" id="adjust-form" class="grid gap-4" novalidate @submit.prevent="submit">
            <dl class="grid grid-cols-2 gap-2 rounded-md bg-canvas p-3 text-sm">
                <dt class="text-ink-muted">Produk</dt>
                <dd class="text-right font-semibold">{{ row.name }}</dd>
                <dt class="text-ink-muted">Stok kini</dt>
                <dd class="text-right font-semibold tabular-nums">{{ formatNumber(baseQty) }}</dd>
            </dl>

            <FormField id="adjust-qty" label="Stok baru" required :error="form.errors.quantity" v-slot="{ describedBy, invalid }">
                <div class="flex items-center gap-3">
                    <Input id="adjust-qty" v-model="form.quantity" type="number" min="0" step="1" inputmode="numeric" class="h-[42px] w-32" :aria-describedby="describedBy" :aria-invalid="invalid" />
                    <span v-if="difference !== null" class="text-sm font-semibold tabular-nums" :class="difference < 0 ? 'text-status-habis-fg' : 'text-status-aman-fg'" aria-live="polite">
                        (selisih {{ difference > 0 ? '+' : difference < 0 ? '−' : '' }}{{ formatNumber(Math.abs(difference)) }})
                    </span>
                </div>
            </FormField>

            <FormField id="adjust-reason" label="Alasan" required :error="form.errors.reason" v-slot="{ describedBy, invalid }">
                <select
                    id="adjust-reason"
                    v-model="form.reason"
                    class="h-[42px] w-full rounded-md border border-input bg-surface px-3 text-base focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                >
                    <option value="" disabled>Pilih alasan…</option>
                    <option v-for="r in reasons" :key="r" :value="r">{{ r }}</option>
                </select>
            </FormField>

            <FormField id="adjust-note" label="Keterangan" required :error="form.errors.note" hint="Contoh: 2 botol bocor." v-slot="{ describedBy, invalid }">
                <Input id="adjust-note" v-model="form.note" maxlength="255" class="h-[42px]" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </FormField>
        </form>

        <template #footer>
            <Button type="button" variant="outline" @click="open = false">Batal</Button>
            <Button type="submit" form="adjust-form" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                {{ form.processing ? 'Menyimpan…' : 'Simpan penyesuaian' }}
            </Button>
        </template>
    </Modal>
</template>
