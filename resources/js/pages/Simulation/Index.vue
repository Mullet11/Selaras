<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatNumber, formatRupiah } from '@/composables/useFormat';
import { marketplaceStyle } from '@/composables/useMarketplace';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { CircleCheck, CircleX, LoaderCircle, Minus, Plus, Trash2 } from 'lucide-vue-next';
import { computed, watch } from 'vue';

type SimProduct = { id: number; name: string; sku: string; price: number; quantity: number; listed_marketplace_ids: number[] };
type SimResult = { ok: boolean; message: string; at: string };
type Line = { product_id: number | ''; qty: number };
type OrderForm = { marketplace_id: number | ''; items: Line[]; idempotency_key: string };

const props = defineProps<{
    marketplaces: MarketplaceOption[];
    products: SimProduct[];
    results: SimResult[];
}>();

const MAX_LINES = 10;

/** Kunci idempotensi dibuat di browser; dibuat ulang hanya setelah server menjawab. */
function newKey(): string {
    return crypto.randomUUID();
}

const form = useForm<OrderForm>({
    marketplace_id: props.marketplaces[0]?.id ?? '',
    items: [{ product_id: '', qty: 1 }],
    idempotency_key: newKey(),
});

const productById = computed(() => new Map(props.products.map((p) => [p.id, p])));

// Produk yang tayang di toko terpilih saja
const available = computed(() =>
    form.marketplace_id === '' ? [] : props.products.filter((p) => p.listed_marketplace_ids.includes(form.marketplace_id as number)),
);

// Ganti toko → buang baris berisi produk yang tidak tayang di toko itu
watch(
    () => form.marketplace_id,
    () => {
        form.items.forEach((line) => {
            if (line.product_id !== '' && !available.value.some((p) => p.id === line.product_id)) line.product_id = '';
        });
    },
);

function productOf(line: Line): SimProduct | undefined {
    return line.product_id === '' ? undefined : productById.value.get(line.product_id);
}

// Total qty yang diminta per produk (beberapa baris bisa berisi produk yang sama)
const requestedByProduct = computed(() => {
    const map = new Map<number, number>();
    form.items.forEach((l) => {
        if (l.product_id !== '') map.set(l.product_id, (map.get(l.product_id) ?? 0) + (Number(l.qty) || 0));
    });
    return map;
});

function isShort(line: Line): boolean {
    const p = productOf(line);
    return !!p && (requestedByProduct.value.get(p.id) ?? 0) > p.quantity;
}

const total = computed(() => form.items.reduce((sum, l) => sum + (productOf(l)?.price ?? 0) * (Number(l.qty) || 0), 0));
const totalQty = computed(() => form.items.reduce((sum, l) => sum + (l.product_id !== '' ? Number(l.qty) || 0 : 0), 0));
const canSubmit = computed(() => form.marketplace_id !== '' && form.items.length > 0 && form.items.every((l) => l.product_id !== '' && l.qty >= 1));

function addLine() {
    if (form.items.length < MAX_LINES) form.items.push({ product_id: '', qty: 1 });
}
function removeLine(i: number) {
    form.items.splice(i, 1);
    if (form.items.length === 0) addLine();
}
function step(line: Line, delta: number) {
    line.qty = Math.min(1000, Math.max(1, (Number(line.qty) || 1) + delta));
}

function itemError(i: number, field: 'product_id' | 'qty'): string | undefined {
    return (form.errors as Record<string, string>)[`items.${i}.${field}`];
}

function submit() {
    form.post(route('simulation.store'), {
        preserveScroll: true,
        onSuccess: (page) => {
            // Pesanan berhasil → kosongkan baris; ditolak → biarkan agar bisa diperbaiki
            if (!(page.props.flash as { error: string | null }).error) {
                form.items = [{ product_id: '', qty: 1 }];
            }
        },
        onFinish: () => (form.idempotency_key = newKey()),
    });
}
</script>

<template>
    <Head title="Simulasi Pesanan" />

    <AppLayout :breadcrumbs="[{ title: 'Simulasi Pesanan', href: '/simulation' }]">
        <h1 class="text-xl font-bold text-ink">Simulasi Pesanan</h1>
        <p class="mb-4 text-sm text-ink-muted">Buat pesanan seolah-olah datang dari toko online. Stok pusat langsung berkurang dan ketiga toko ikut diperbarui.</p>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <form class="grid gap-5 rounded-lg border border-line bg-surface p-4 sm:p-6" novalidate @submit.prevent="submit">
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-ink">Pesanan dari toko</legend>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <label
                            v-for="m in marketplaces"
                            :key="m.id"
                            class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3 py-2 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-focus"
                            :class="form.marketplace_id === m.id ? 'border-daun-700 bg-daun-50' : 'border-line-strong'"
                        >
                            <input v-model="form.marketplace_id" type="radio" name="marketplace" :value="m.id" class="sr-only" />
                            <span class="inline-flex size-6 items-center justify-center rounded text-xs font-semibold text-white" :class="marketplaceStyle(m.code).bg" aria-hidden="true">
                                {{ marketplaceStyle(m.code).initial }}
                            </span>
                            <span class="font-semibold">{{ m.name }}</span>
                        </label>
                    </div>
                    <p v-if="form.errors.marketplace_id" class="mt-1 text-sm text-status-habis-fg">{{ form.errors.marketplace_id }}</p>
                </fieldset>

                <fieldset class="grid gap-3">
                    <legend class="mb-2 text-sm font-semibold text-ink">Barang</legend>

                    <div v-for="(line, i) in form.items" :key="i" class="grid gap-2 rounded-md border border-line p-3 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-start">
                        <div>
                            <label :for="`item-${i}`" class="sr-only">Produk baris {{ i + 1 }}</label>
                            <select
                                :id="`item-${i}`"
                                v-model="line.product_id"
                                class="h-11 w-full rounded-md border border-input bg-surface px-3 text-base focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                :aria-invalid="!!itemError(i, 'product_id')"
                            >
                                <option value="" disabled>Pilih produk…</option>
                                <option v-for="p in available" :key="p.id" :value="p.id" :disabled="p.quantity === 0">
                                    {{ p.name }} ({{ p.sku }}){{ p.quantity === 0 ? ' — habis' : '' }}
                                </option>
                            </select>
                            <p v-if="productOf(line)" class="mt-1 text-sm" :class="isShort(line) ? 'font-semibold text-status-habis-fg' : 'text-ink-muted'">
                                Stok tersedia {{ formatNumber(productOf(line)!.quantity) }} · {{ formatRupiah(productOf(line)!.price) }}
                                <template v-if="isShort(line)"> — melebihi stok, pesanan akan ditolak</template>
                            </p>
                            <p v-if="itemError(i, 'product_id')" class="mt-1 text-sm text-status-habis-fg">{{ itemError(i, 'product_id') }}</p>
                        </div>

                        <div class="flex items-center gap-1">
                            <Button type="button" variant="outline" size="icon" class="size-11" :aria-label="`Kurangi jumlah baris ${i + 1}`" @click="step(line, -1)">
                                <Minus aria-hidden="true" />
                            </Button>
                            <label :for="`qty-${i}`" class="sr-only">Jumlah baris {{ i + 1 }}</label>
                            <Input :id="`qty-${i}`" v-model.number="line.qty" type="number" min="1" max="1000" inputmode="numeric" class="h-11 w-20 text-center tabular-nums" />
                            <Button type="button" variant="outline" size="icon" class="size-11" :aria-label="`Tambah jumlah baris ${i + 1}`" @click="step(line, 1)">
                                <Plus aria-hidden="true" />
                            </Button>
                        </div>

                        <Button type="button" variant="ghost" size="icon" class="size-11 justify-self-end" :aria-label="`Hapus baris ${i + 1}`" @click="removeLine(i)">
                            <Trash2 aria-hidden="true" />
                        </Button>
                        <p v-if="itemError(i, 'qty')" class="text-sm text-status-habis-fg sm:col-span-3">{{ itemError(i, 'qty') }}</p>
                    </div>

                    <Button type="button" variant="outline" class="justify-self-start" :disabled="form.items.length >= MAX_LINES" @click="addLine">
                        <Plus aria-hidden="true" /> Tambah barang
                    </Button>
                    <p v-if="form.errors.items" class="text-sm text-status-habis-fg">{{ form.errors.items }}</p>
                </fieldset>

                <div class="flex flex-col gap-3 border-t border-line pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-ink-muted">
                        {{ formatNumber(totalQty) }} barang · Total <strong class="text-base text-ink">{{ formatRupiah(total) }}</strong>
                    </p>
                    <Button type="submit" class="h-11" :disabled="form.processing || !canSubmit">
                        <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                        {{ form.processing ? 'Memproses…' : 'Buat pesanan' }}
                    </Button>
                </div>
            </form>

            <section aria-labelledby="hasil-terakhir" class="rounded-lg border border-line bg-surface p-4">
                <h2 id="hasil-terakhir" class="mb-3 font-semibold text-ink">Hasil terakhir</h2>
                <EmptyState v-if="results.length === 0" title="Belum ada pesanan" description="Hasil simulasi akan muncul di sini." />
                <ol v-else class="grid gap-3" aria-live="polite">
                    <li v-for="(r, i) in results" :key="i" class="flex gap-2 text-sm">
                        <CircleCheck v-if="r.ok" class="mt-0.5 size-4 shrink-0 text-status-aman-fg" aria-label="Berhasil" />
                        <CircleX v-else class="mt-0.5 size-4 shrink-0 text-status-habis-fg" aria-label="Ditolak" />
                        <div>
                            <p class="text-ink">{{ r.message }}</p>
                            <p class="text-xs text-ink-muted">{{ formatDateTime(r.at) }}</p>
                        </div>
                    </li>
                </ol>
            </section>
        </div>
    </AppLayout>
</template>
