<?php

namespace App\Services\Shopify;

use App\Integrations\Shopify\ShopifyApi;
use App\Integrations\Shopify\ShopifyException;
use App\Models\MarketplaceListing;
use App\Models\Product;
use App\Models\ShopifyConnection;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Data produk mengalir satu arah: SELARAS → Shopify.
 * Produk baru dibuat lewat antrean yang dikerjakan ShopifySync, sedikit demi sedikit,
 * agar pesanan dan stok tetap tersinkron selama pengiriman banyak produk.
 */
class ShopifyProductExport
{
    public const SCOPE = 'write_products';

    private const PER_RUN = 5;

    public function __construct(private ShopifyApi $api, private StockService $stock, private ShopifyConnector $connector)
    {
    }

    /** Produk SELARAS yang belum punya pasangan di Shopify. */
    public function missing(ShopifyConnection $connection): Builder
    {
        return Product::query()->whereDoesntHave('listings', fn ($q) => $q->where('marketplace_id', $connection->marketplace_id));
    }

    /** Masukkan semua produk yang belum ada di Shopify ke antrean. Mengembalikan jumlahnya. */
    public function queueMissing(ShopifyConnection $connection): int
    {
        $this->ensureScope();

        return $this->missing($connection)->whereNull('shopify_queued_at')->update(['shopify_queued_at' => now(), 'shopify_error' => null]);
    }

    /** Kerjakan sebagian antrean. Kegagalan satu produk dicatat dan tidak menghentikan produk lain. */
    public function createQueued(ShopifyConnection $connection, SyncJournal $journal): void
    {
        $queued = $this->missing($connection)->whereNotNull('shopify_queued_at')->orderBy('id')->limit(self::PER_RUN)->get();
        if ($queued->isEmpty()) {
            return;
        }

        $remote = collect($this->api->variants($connection->location_id))->groupBy('sku');

        foreach ($queued as $product) {
            try {
                $same = $remote->get($product->sku, collect());
                match ($same->count()) {
                    0 => $this->create($connection, $product, $journal),
                    // SKU sudah ada di Shopify: pasangkan, jangan membuat kembarannya
                    1 => $this->connector->link($connection, $same->first()['variant_id'], User::shopifySync()),
                    default => throw new ShopifyException("SKU {$product->sku} dipakai lebih dari satu produk di Shopify."),
                };
                $product->forceFill(['shopify_queued_at' => null, 'shopify_error' => null])->save();
            } catch (ShopifyException $e) {
                $product->forceFill(['shopify_queued_at' => null, 'shopify_error' => mb_substr($e->getMessage(), 0, 255)])->save();
                $journal->record('product_failed', 'error', "{$product->sku} gagal dibuat di Shopify. {$e->getMessage()}", $product);
            }
        }
    }

    /** Kirim perubahan SKU, nama, kategori, dan harga yang belum sampai di Shopify. */
    public function pushDetails(ShopifyConnection $connection, SyncJournal $journal): void
    {
        $listings = MarketplaceListing::where('marketplace_id', $connection->marketplace_id)
            ->where('details_pending', true)->orderBy('id')->limit(self::PER_RUN * 2)->get();

        foreach ($listings as $listing) {
            // Penanda dilepas SEBELUM data dibaca, jadi perubahan yang masuk selama pengiriman memasangnya lagi
            $listing->forceFill(['details_pending' => false])->save();
            $product = $listing->product()->first();
            $wanted = $this->details($product);

            try {
                $saved = $this->api->updateProduct($listing->external_product_id, $listing->external_variant_id, $wanted);
                if ($saved !== $wanted) {
                    throw new ShopifyException('Data di Shopify belum sama setelah dikirim.');
                }
                $listing->forceFill(['details_error' => null, 'external_title' => $product->name])->save();
                $journal->record('product_updated', 'success', "{$product->sku}: nama, kategori, dan harga di Shopify sama dengan SELARAS.", $product);
            } catch (ShopifyException $e) {
                $message = mb_substr($e->getMessage(), 0, 255);
                if ($listing->details_error !== $message) {
                    $journal->record('product_failed', 'error', "{$product->sku}: perubahan data belum sampai di Shopify. {$message}", $product);
                }
                $listing->forceFill(['details_pending' => true, 'details_error' => $message])->save();
            }
        }
    }

    private function create(ShopifyConnection $connection, Product $product, SyncJournal $journal): void
    {
        // Jumlah dan mutasi terakhir dibaca bersama; perubahan sesudahnya dikirim putaran berikutnya
        [$qty, $movementId] = DB::transaction(fn () => [
            $this->stock->lock($product)->quantity,
            (int) StockMovement::where('product_id', $product->id)->max('id'),
        ]);
        $wanted = $this->details($product);

        $created = $this->api->createProduct($wanted, $qty, $connection->location_id);

        $listing = new MarketplaceListing;
        $listing->forceFill([
            'product_id' => $product->id,
            'marketplace_id' => $connection->marketplace_id,
            'synced_qty' => $created['available'],
            'synced_at' => now(),
            'external_product_id' => $created['product_id'],
            'external_variant_id' => $created['variant_id'],
            'external_inventory_item_id' => $created['inventory_item_id'],
            'external_title' => $product->name,
            // Putaran berikutnya membaca ulang stoknya sebelum menyebutnya tersinkron
            'sync_status' => 'pending',
            'confirmed_qty' => $qty,
            'confirmed_movement_id' => $movementId,
            'confirmed_at' => now(),
            'linked_at' => $this->api->client->serverTime(),
        ])->save();

        $journal->record('product_created', 'success', "{$product->sku} dibuat di Shopify dengan stok {$qty}.", $product, central: $qty, shopify: $created['available']);
    }

    /** @return array{sku: string, title: string, category: string, price: int} */
    private function details(Product $product): array
    {
        return ['sku' => $product->sku, 'title' => $product->name, 'category' => $product->category, 'price' => $product->price];
    }

    private function ensureScope(): void
    {
        if (in_array(self::SCOPE, $this->api->shop()['scopes'], true)) {
            return;
        }
        // Izin bisa baru saja disetujui, sedangkan token lama masih membawa izin lama
        $this->api->client->forgetToken();
        if (! in_array(self::SCOPE, $this->api->shop()['scopes'], true)) {
            throw new ShopifyException('Aplikasi Shopify belum punya izin write_products. Tambahkan di versi baru aplikasi, lalu setujui di admin Shopify.');
        }
    }
}
