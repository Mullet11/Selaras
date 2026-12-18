<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import ProductImage from '@/components/ProductImage.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatNumber, formatRupiah } from '@/composables/useFormat';
import { marketplaceStyle, shortMarketplaceName } from '@/composables/useMarketplace';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MarketplaceOption, SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { CircleCheck, CircleX, LoaderCircle, Minus, Plus, Trash2, TriangleAlert, Zap } from 'lucide-vue-next';
import { computed, watch } from 'vue';

type SimProduct = {
    id: number;
    name: string;
    sku: string;
    category: string;
    image_url: string | null;
    price: number;
    quantity: number;
    listed_marketplace_ids: number[];
};
type SimResult = { ok: boolean; message: string; at: string; marketplace_code?: string; order_code?: string | null };
type Line = { product_id: number | ''; qty: number };
type OrderForm = { marketplace_id: number | ''; items: Line[]; idempotency_key: string };
type OversellResult = {
    n: number;
    product: { id: number; sku: string; name: string };
    marketplace: string;
    accepted: number;
    rejected: number;
    errors: number;
    final_qty: number;
    restored_to: number | null;
    passed: boolean;
    duration_ms: number;
    lines: string[];
    at: string;
};

const props = defineProps<{
    marketplaces: MarketplaceOption[];
    products: SimProduct[];
    results: SimResult[];
    oversellResult: OversellResult | null;
}>();

const page = usePage<SharedData>();
const canOversell = computed(() => !!page.props.auth.can?.oversellTest);

// Uji oversell (Owner): proses paralel sungguhan di server, lihat OversellTestRunner
const oversellForm = useForm({ n: 5 });
function runOversell() {
    oversellForm.post(route('simulation.oversell'), { preserveScroll: true });
}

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
const productCount = computed(() => requestedByProduct.value.size);
const selectedStore = computed(() => props.marketplaces.find((m) => m.id === form.marketplace_id) ?? null);

// Pesan peringatan di atas daftar barang bila ada produk yang diminta melebihi stok
const shortages = computed(() =>
    [...requestedByProduct.value.entries()]
        .map(([id, qty]) => ({ product: productById.value.get(id), qty }))
        .filter((s): s is { product: SimProduct; qty: number } => !!s.product && s.qty > s.product.quantity),
);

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
        <PageHeader title="Simulasi Pesanan" subtitle="Uji pengurangan stok dan perlindungan oversell sebelum pesanan masuk">
            <form v-if="canOversell" class="flex items-center gap-2" @submit.prevent="runOversell">
                <label for="oversell-n" class="sr-only">Jumlah pesanan serentak</label>
                <select
                    id="oversell-n"
                    v-model.number="oversellForm.n"
                    class="h-10 rounded-md border border-input bg-surface px-2 text-base text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <option :value="2">2</option>
                    <option :value="5">5</option>
                    <option :value="10">10</option>
                </select>
                <Button type="submit" variant="outline" size="header" :disabled="oversellForm.processing">
                    <LoaderCircle v-if="oversellForm.processing" class="animate-spin" aria-hidden="true" />
                    <Zap v-else aria-hidden="true" />
                    {{ oversellForm.processing ? 'Menguji…' : `Uji oversell (${oversellForm.n} pesanan serentak)` }}
                </Button>
            </form>
        </PageHeader>

        <form class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22.5rem]" novalidate @submit.prevent="submit">
            <div class="grid gap-6">
                <!-- Langkah 1 -->
                <fieldset class="rounded-lg border border-line bg-surface p-[25px]">
                    <legend class="float-left mb-4 w-full text-lg font-bold leading-[26px] text-ink">Langkah 1: Pilih marketplace</legend>
                    <div class="clear-both grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <label
                            v-for="m in marketplaces"
                            :key="m.id"
                            class="flex min-h-[78px] cursor-pointer items-center gap-3 rounded-lg px-4 py-3 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-focus"
                            :class="form.marketplace_id === m.id ? 'border-2 border-daun-700 bg-daun-50' : 'border border-line hover:border-line-strong'"
                        >
                            <input v-model="form.marketplace_id" type="radio" name="marketplace" :value="m.id" class="sr-only" />
                            <span class="inline-flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold text-white" :class="marketplaceStyle(m.code).bg" aria-hidden="true">
                                {{ marketplaceStyle(m.code).initial }}
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate text-base font-semibold text-ink">{{ shortMarketplaceName(m.name) }}</span>
                                <span class="block text-sm" :class="form.marketplace_id === m.id ? 'font-semibold text-daun-700' : 'text-ink-muted'">
                                    {{ form.marketplace_id === m.id ? 'Dipilih' : 'Simulasi' }}
                                </span>
                            </span>
                        </label>
                    </div>
                    <p v-if="form.errors.marketplace_id" class="mt-2 text-sm text-status-habis-fg">{{ form.errors.marketplace_id }}</p>
                </fieldset>

                <!-- Langkah 2 -->
                <fieldset class="rounded-lg border border-line bg-surface p-[25px]">
                    <legend class="sr-only">Langkah 2: Tambah produk</legend>
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="text-lg font-bold leading-[26px] text-ink" aria-hidden="true">Langkah 2: Tambah produk</h2>
                        <Button type="button" variant="text" size="inline" :disabled="form.items.length >= MAX_LINES" @click="addLine">
                            <Plus aria-hidden="true" /> Tambah baris
                        </Button>
                    </div>

                    <div
                        v-if="shortages.length"
                        class="mb-4 flex items-start gap-2 rounded-md border border-[#F3B7B2] bg-status-habis-bg px-3 py-2.5 text-sm text-status-habis-fg"
                        role="alert"
                    >
                        <TriangleAlert class="mt-0.5 size-[18px] shrink-0" aria-hidden="true" />
                        <p>
                            <template v-for="(sh, i) in shortages" :key="sh.product.id">
                                <template v-if="i > 0"> </template>Stok {{ sh.product.name }} tinggal {{ formatNumber(sh.product.quantity) }}, diminta {{ formatNumber(sh.qty) }}.
                            </template>
                            Pesanan akan ditolak.
                        </p>
                    </div>

                    <ul class="overflow-hidden rounded-lg border border-line">
                        <li
                            v-for="(line, i) in form.items"
                            :key="i"
                            class="grid gap-3 border-t border-line px-3 py-3 first:border-t-0 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center"
                        >
                            <div class="flex min-w-0 items-start gap-3">
                            <ProductImage
                                :src="productOf(line)?.image_url ?? null"
                                :name="productOf(line)?.name ?? 'Belum dipilih'"
                                :category="productOf(line)?.category ?? null"
                                size="sm"
                            />
                            <div class="min-w-0 flex-1">
                                <label :for="`item-${i}`" class="sr-only">Produk baris {{ i + 1 }}</label>
                                <select
                                    :id="`item-${i}`"
                                    v-model="line.product_id"
                                    class="h-10 w-full rounded-md border border-input bg-surface px-3 text-base font-semibold text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    :aria-invalid="!!itemError(i, 'product_id')"
                                >
                                    <option value="" disabled>Pilih produk…</option>
                                    <option v-for="p in available" :key="p.id" :value="p.id" :disabled="p.quantity === 0">
                                        {{ p.name }} ({{ p.sku }}){{ p.quantity === 0 ? ' — habis' : '' }}
                                    </option>
                                </select>
                                <p v-if="productOf(line)" class="mt-1 text-sm" :class="isShort(line) ? 'font-semibold text-status-habis-fg' : 'text-ink-muted'">
                                    {{ formatRupiah(productOf(line)!.price) }} · Stok live: {{ formatNumber(productOf(line)!.quantity) }}
                                </p>
                                <p v-if="itemError(i, 'product_id')" class="mt-1 text-sm text-status-habis-fg">{{ itemError(i, 'product_id') }}</p>
                            </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    class="inline-flex size-9 items-center justify-center rounded-md border border-line-strong bg-surface text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                    :aria-label="`Kurangi jumlah baris ${i + 1}`"
                                    @click="step(line, -1)"
                                >
                                    <Minus class="size-4" aria-hidden="true" />
                                </button>
                                <label :for="`qty-${i}`" class="sr-only">Jumlah baris {{ i + 1 }}</label>
                                <input
                                    :id="`qty-${i}`"
                                    v-model.number="line.qty"
                                    type="number"
                                    min="1"
                                    max="1000"
                                    inputmode="numeric"
                                    class="h-9 w-14 rounded-md border border-transparent bg-transparent text-center text-base font-semibold tabular-nums text-ink [appearance:textfield] hover:border-line focus-visible:border-input focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                                />
                                <button
                                    type="button"
                                    class="inline-flex size-9 items-center justify-center rounded-md border border-line-strong bg-surface text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                    :aria-label="`Tambah jumlah baris ${i + 1}`"
                                    @click="step(line, 1)"
                                >
                                    <Plus class="size-4" aria-hidden="true" />
                                </button>
                            </div>

                            <button
                                type="button"
                                class="inline-flex size-9 items-center justify-center justify-self-end rounded-md text-ink-muted hover:bg-canvas hover:text-status-habis-fg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                :aria-label="`Hapus baris ${i + 1}`"
                                @click="removeLine(i)"
                            >
                                <Trash2 class="size-4" aria-hidden="true" />
                            </button>
                            <p v-if="itemError(i, 'qty')" class="text-sm text-status-habis-fg sm:col-span-3">{{ itemError(i, 'qty') }}</p>
                        </li>
                    </ul>
                    <p v-if="form.errors.items" class="mt-2 text-sm text-status-habis-fg">{{ form.errors.items }}</p>
                </fieldset>

                <!-- Hasil terakhir -->
                <section aria-labelledby="hasil-terakhir" class="rounded-lg border border-line bg-surface p-[25px]">
                    <h2 id="hasil-terakhir" class="mb-4 text-lg font-bold leading-[26px] text-ink">Hasil terakhir</h2>
                    <p v-if="results.length === 0" class="text-sm text-ink-muted">Belum ada pesanan. Hasil simulasi akan muncul di sini.</p>
                    <ol v-else class="overflow-hidden rounded-lg border border-line" aria-live="polite">
                        <li v-for="(r, i) in results" :key="i" class="flex items-center gap-3 border-t border-line px-3 py-3 first:border-t-0">
                            <span
                                v-if="r.marketplace_code"
                                class="inline-flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white"
                                :class="marketplaceStyle(r.marketplace_code).bg"
                                aria-hidden="true"
                                >{{ marketplaceStyle(r.marketplace_code).initial }}</span
                            >
                            <template v-else>
                                <CircleCheck v-if="r.ok" class="size-5 shrink-0 text-status-aman-fg" aria-hidden="true" />
                                <CircleX v-else class="size-5 shrink-0 text-status-habis-fg" aria-hidden="true" />
                            </template>
                            <div class="min-w-0 flex-1">
                                <p class="text-base font-semibold text-ink">{{ r.order_code ?? (r.ok ? 'Pesanan dibuat' : 'Pesanan ditolak') }}</p>
                                <p class="text-sm text-ink-muted">{{ r.message }} · {{ formatDateTime(r.at) }}</p>
                            </div>
                            <StatusBadge :tone="r.ok ? 'green' : 'red'">{{ r.ok ? 'Berhasil' : 'Ditolak' }}</StatusBadge>
                        </li>
                    </ol>
                </section>
            </div>

            <!-- Kolom kanan: ringkasan -->
            <div class="grid gap-6 lg:sticky lg:top-6">
                <section aria-labelledby="ringkasan" class="rounded-lg border border-line bg-surface p-[25px]">
                    <h2 id="ringkasan" class="mb-4 text-lg font-bold leading-[26px] text-ink">Ringkasan pesanan</h2>
                    <dl class="text-base">
                        <div class="flex justify-between gap-3 border-b border-line py-2.5">
                            <dt class="text-ink-muted">Marketplace</dt>
                            <dd class="text-right text-ink">{{ selectedStore ? shortMarketplaceName(selectedStore.name) : '—' }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 border-b border-line py-2.5">
                            <dt class="text-ink-muted">Jumlah item</dt>
                            <dd class="text-right tabular-nums text-ink">{{ formatNumber(totalQty) }} pcs ({{ productCount }} produk)</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3 pt-3">
                            <dt class="font-semibold text-ink">Total</dt>
                            <dd class="text-lg font-bold tabular-nums text-ink">{{ formatRupiah(total) }}</dd>
                        </div>
                    </dl>
                    <button
                        type="submit"
                        class="mt-5 inline-flex h-10 w-full items-center justify-center gap-2 rounded-md text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                        :class="form.processing ? 'cursor-wait bg-line text-ink-muted' : canSubmit ? 'bg-daun-700 text-white hover:bg-daun-800' : 'cursor-not-allowed bg-line text-ink-muted'"
                        :disabled="form.processing || !canSubmit"
                    >
                        <LoaderCircle v-if="form.processing" class="size-4 animate-spin" aria-hidden="true" />
                        {{ form.processing ? 'Memproses…' : 'Proses pesanan' }}
                    </button>
                </section>

                <section v-if="canOversell && oversellResult" aria-labelledby="uji-oversell" class="rounded-lg border border-line bg-surface p-[25px]" aria-live="polite">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 id="uji-oversell" class="text-lg font-bold leading-[26px] text-ink">Hasil uji oversell</h2>
                        <StatusBadge :tone="oversellResult.passed ? 'green' : 'red'">{{ oversellResult.passed ? 'Lulus' : 'Gagal' }}</StatusBadge>
                    </div>
                    <p class="text-sm text-ink">
                        {{ oversellResult.accepted }} diterima, {{ oversellResult.rejected }} ditolak<template v-if="oversellResult.errors">, {{ oversellResult.errors }} error</template>
                        dari {{ oversellResult.n }} pesanan serentak.
                    </p>
                    <dl class="mt-3 grid grid-cols-[auto,1fr] gap-x-3 gap-y-1 text-sm text-ink-muted">
                        <dt>Produk</dt>
                        <dd class="text-right text-ink">{{ oversellResult.product.name }}</dd>
                        <dt>Toko</dt>
                        <dd class="text-right text-ink">{{ oversellResult.marketplace }}</dd>
                        <dt>Stok akhir</dt>
                        <dd class="text-right font-semibold text-ink">{{ oversellResult.final_qty }}</dd>
                        <dt>Durasi</dt>
                        <dd class="text-right">{{ formatNumber(oversellResult.duration_ms) }} ms</dd>
                        <dt>Waktu</dt>
                        <dd class="text-right">{{ formatDateTime(oversellResult.at) }}</dd>
                    </dl>
                    <details class="mt-3">
                        <summary class="cursor-pointer text-[13px] font-semibold text-daun-700">Rincian per proses</summary>
                        <pre class="mt-1 overflow-x-auto whitespace-pre-wrap text-xs">{{ oversellResult.lines.join('\n') }}</pre>
                    </details>
                    <p v-if="oversellResult.restored_to !== null" class="mt-2 text-xs text-ink-muted">
                        Stok demo sudah dikembalikan ke {{ oversellResult.restored_to }} (tercatat di audit log).
                    </p>
                </section>
                <p v-else-if="canOversell" class="text-sm text-ink-muted">
                    Uji oversell (khusus Owner): server menjalankan beberapa pesanan bersamaan untuk produk demo berstok 1. Seharusnya hanya 1 yang diterima; stok
                    demo dikembalikan setelahnya.
                </p>
            </div>
        </form>
    </AppLayout>
</template>
