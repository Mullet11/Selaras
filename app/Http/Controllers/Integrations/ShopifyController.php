<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Integrations\Shopify\ShopifyApi;
use App\Integrations\Shopify\ShopifyException;
use App\Models\MarketplaceListing;
use App\Models\Product;
use App\Models\ShopifyConnection;
use App\Models\ShopifySyncLog;
use App\Services\Shopify\ShopifyConnector;
use App\Services\Shopify\ShopifyProductExport;
use App\Services\Shopify\ShopifyStockSync;
use App\Services\Shopify\ShopifySync;
use App\Services\Shopify\SyncJournal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Halaman status integrasi Shopify. Membuka atau menyegarkan halaman hanya membaca database, bukan API. */
class ShopifyController extends Controller
{
    private const LOG_LIMIT = 25;

    public function __construct(private ShopifyApi $api, private ShopifySync $sync, private ShopifyProductExport $export)
    {
    }

    public function index(Request $request): Response
    {
        $canManage = $request->user()->can('manage-integration');
        $canSync = $request->user()->can('sync-integration');

        return Inertia::render('Integrations/Shopify', [
            'configured' => $this->api->client->isConfigured(),
            'connection' => fn () => $this->connection(),
            'listings' => fn () => $this->listings(),
            // Riwayat rinci hanya untuk Owner dan Admin Gudang; Staf cukup melihat saldo dan status
            'logs' => fn () => $canSync ? $this->logs() : null,
            'export' => fn () => $canManage ? $this->exportStatus() : null,
            // Satu-satunya prop yang memanggil Shopify, dan hanya bila diminta lewat tombol
            'catalog' => Inertia::optional(fn () => $canManage ? $this->catalog() : null),
            'can' => ['manage' => $canManage, 'sync' => $canSync],
        ]);
    }

    public function connect(Request $request, ShopifyConnector $connector): RedirectResponse
    {
        Gate::authorize('manage-integration');

        return $this->attempt(function () use ($request, $connector) {
            $connection = $connector->connect($request->user());

            return "Akses ke {$connection->shop_name} berhasil diperiksa.";
        });
    }

    public function run(Request $request): RedirectResponse
    {
        Gate::authorize('sync-integration');

        return $this->attempt(function () use ($request) {
            $r = $this->sync->run($this->current(), $request->user());

            return $r['imported'] + $r['cancelled'] + $r['review'] > 0
                ? "Selesai: {$r['imported']} pesanan baru, {$r['cancelled']} pembatalan, {$r['review']} perlu ditinjau."
                : "Selesai: {$r['read']} pesanan dibaca, tidak ada yang baru.";
        });
    }

    public function link(Request $request, ShopifyConnector $connector): RedirectResponse
    {
        Gate::authorize('manage-integration');
        $variantId = $request->validate(['variant_id' => ['required', 'string', 'regex:#^gid://shopify/ProductVariant/\d+$#']])['variant_id'];

        return $this->attempt(fn () => $this->sync->exclusively(function () use ($request, $connector, $variantId) {
            $listing = $connector->link($this->current(), $variantId, $request->user());

            return "{$listing->product->name} terhubung ke Shopify.";
        }));
    }

    /** Antrekan semua produk SELARAS yang belum ada di Shopify. Pembuatannya dikerjakan pemantau. */
    public function export(): RedirectResponse
    {
        Gate::authorize('manage-integration');

        return $this->attempt(function () {
            $count = $this->export->queueMissing($this->current());

            return $count > 0 ? "{$count} produk masuk antrean ke Shopify." : 'Tidak ada produk baru untuk dikirim.';
        });
    }

    public function unlink(Request $request, MarketplaceListing $listing, ShopifyConnector $connector): RedirectResponse
    {
        Gate::authorize('manage-integration');
        $this->ensureLinked($listing);

        return $this->attempt(fn () => $this->sync->exclusively(function () use ($request, $connector, $listing) {
            $connector->unlink($listing, $request->user());

            return "{$listing->product->name} diputus dari Shopify.";
        }));
    }

    public function resolve(Request $request, MarketplaceListing $listing, ShopifyStockSync $stockSync): RedirectResponse
    {
        Gate::authorize('manage-integration');
        $this->ensureLinked($listing);
        $source = $request->validate(['source' => ['required', Rule::in(['selaras', 'shopify'])]])['source'];

        return $this->attempt(fn () => $this->sync->exclusively(function () use ($request, $listing, $stockSync, $source) {
            $listing->refresh();
            if ($listing->sync_status !== 'conflict') {
                throw new ShopifyException('Produk ini tidak sedang konflik.');
            }

            $journal = new SyncJournal($this->api->client, $request->user());
            $source === 'selaras'
                ? $stockSync->resolveWithCentral($this->current(), $listing, $journal)
                : $stockSync->resolveWithShopify($this->current(), $listing, $request->user(), $journal);

            return $source === 'selaras' ? 'Stok SELARAS dikirim ke Shopify.' : 'Stok pusat disamakan dengan Shopify.';
        }));
    }

    private function attempt(callable $action): RedirectResponse
    {
        try {
            return back()->with('success', $action());
        } catch (ShopifyException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function current(): ShopifyConnection
    {
        return ShopifyConnection::current() ?? throw new ShopifyException('Toko belum terhubung.');
    }

    private function ensureLinked(MarketplaceListing $listing): void
    {
        abort_unless($listing->external_variant_id !== null, 404);
    }

    private function connection(): ?array
    {
        $c = ShopifyConnection::current();

        return $c ? [
            'shop_name' => $c->shop_name,
            'shop_domain' => $c->shop_domain,
            'location_name' => $c->location_name,
            'api_version' => config('services.shopify.api_version'),
            'last_success_at' => $c->last_success_at?->toIso8601String(),
            'last_error' => $c->last_error,
            'monitor_alive' => $c->monitorIsAlive(),
        ] : null;
    }

    private function listings()
    {
        return MarketplaceListing::query()
            ->with('product.stock')
            ->whereNotNull('external_variant_id')
            // Yang butuh perhatian dulu, lalu yang stoknya paling baru berubah
            ->orderByRaw("CASE sync_status WHEN 'conflict' THEN 0 WHEN 'error' THEN 1 WHEN 'verified' THEN 3 ELSE 2 END")
            ->orderByDesc('confirmed_at')
            ->orderBy('id')
            ->get()
            ->map(fn (MarketplaceListing $l) => [
                'id' => $l->id,
                'sku' => $l->product->sku,
                'name' => $l->product->name,
                'category' => $l->product->category,
                'image_url' => $l->product->imageUrl(),
                'central_qty' => $l->product->stock->quantity,
                'shopify_qty' => $l->synced_qty,
                'read_at' => $l->synced_at?->toIso8601String(),
                'verified_at' => $l->confirmed_at?->toIso8601String(),
                'status' => $l->sync_status,
                'message' => $l->sync_message ?? $l->details_error,
                'details_pending' => $l->details_pending,
            ]);
    }

    private function exportStatus(): ?array
    {
        $connection = ShopifyConnection::current();
        if (! $connection) {
            return null;
        }
        $missing = $this->export->missing($connection);

        return [
            'missing' => (clone $missing)->whereNull('shopify_queued_at')->count(),
            'queued' => (clone $missing)->whereNotNull('shopify_queued_at')->count(),
            'errors' => (clone $missing)->whereNotNull('shopify_error')->orderBy('id')->get(['sku', 'name', 'shopify_error'])
                ->map(fn (Product $p) => ['sku' => $p->sku, 'name' => $p->name, 'message' => $p->shopify_error]),
        ];
    }

    private function logs()
    {
        return ShopifySyncLog::query()
            ->with(['order:id,code', 'user:id,name'])
            ->latest('id')
            ->limit(self::LOG_LIMIT)
            ->get()
            ->map(fn (ShopifySyncLog $l) => [
                'id' => $l->id,
                'created_at' => $l->created_at->toIso8601String(),
                'level' => $l->level,
                'message' => $l->message,
                'actor' => $l->user?->name ?? 'Otomatis',
                'order_id' => $l->order_id,
                'order_code' => $l->order?->code,
                'request_id' => $l->request_id,
            ]);
    }

    /** Varian di Shopify yang belum terhubung, dengan pasangan SKU-nya di SELARAS bila ada. */
    private function catalog(): array
    {
        try {
            $linked = MarketplaceListing::whereNotNull('external_variant_id')->pluck('external_variant_id')->all();
            $variants = collect($this->api->variants($this->current()->location_id))->reject(fn ($v) => in_array($v['variant_id'], $linked, true));
            $local = Product::with('stock')->whereIn('sku', $variants->pluck('sku'))->get()->keyBy('sku');

            return ['error' => null, 'items' => $variants->map(fn ($v) => [
                'variant_id' => $v['variant_id'],
                'sku' => $v['sku'],
                'title' => $v['title'],
                'price' => $v['price'],
                'available' => $v['available'],
                'local_name' => $local->get($v['sku'])?->name,
                'local_qty' => $local->get($v['sku'])?->stock?->quantity,
            ])->values()];
        } catch (ShopifyException $e) {
            return ['error' => $e->getMessage(), 'items' => []];
        }
    }
}
