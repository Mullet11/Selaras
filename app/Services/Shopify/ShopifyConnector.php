<?php

namespace App\Services\Shopify;

use App\Integrations\Shopify\ShopifyApi;
use App\Integrations\Shopify\ShopifyException;
use App\Models\Marketplace;
use App\Models\MarketplaceListing;
use App\Models\Product;
use App\Models\ShopifyConnection;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;

/** Menghubungkan toko dan memasangkan varian Shopify dengan produk SELARAS. */
class ShopifyConnector
{
    public const MARKETPLACE_CODE = 'shopify';

    private const REQUIRED_SCOPES = ['read_products', 'read_inventory', 'write_inventory', 'read_locations', 'read_orders'];

    public function __construct(private ShopifyApi $api, private StockService $stock)
    {
    }

    /** Baca identitas toko dari Shopify, periksa izin, lalu simpan koneksinya. Aman dijalankan berulang. */
    public function connect(User $actor): ShopifyConnection
    {
        $shop = $this->api->shop();

        if ($shop['domain'] !== $this->api->client->domain()) {
            throw new ShopifyException("Shopify menjawab sebagai {$shop['domain']}, berbeda dari domain di .env.");
        }
        if ($shop['currency'] !== 'IDR') {
            throw new ShopifyException("Mata uang toko {$shop['currency']}. SELARAS hanya mendukung rupiah (IDR).");
        }
        if ($missing = array_diff(self::REQUIRED_SCOPES, $shop['scopes'])) {
            throw new ShopifyException('Izin aplikasi Shopify kurang: '.implode(', ', $missing).'.');
        }
        if (count($shop['locations']) !== 1) {
            throw new ShopifyException('SELARAS mendukung toko dengan tepat satu lokasi stok aktif. Toko ini punya '.count($shop['locations']).'.');
        }

        return DB::transaction(function () use ($shop, $actor) {
            $marketplace = Marketplace::updateOrCreate(
                ['code' => self::MARKETPLACE_CODE],
                ['name' => 'Shopify', 'is_active' => true],
            );

            $existing = ShopifyConnection::where('marketplace_id', $marketplace->id)->first();
            $location = $shop['locations'][0];
            if ($existing && ($existing->shop_domain !== $shop['domain'] || $existing->location_id !== $location['id'])
                && $marketplace->listings()->exists()) {
                throw new ShopifyException('Toko atau lokasi stok berubah. Putuskan dulu semua produk yang terhubung.');
            }

            $connection = ShopifyConnection::updateOrCreate(['marketplace_id' => $marketplace->id], [
                'shop_domain' => $shop['domain'],
                'shop_name' => $shop['name'],
                'currency' => $shop['currency'],
                'location_id' => $location['id'],
                'location_name' => $location['name'],
                'cursor_until' => $existing->cursor_until ?? $this->api->client->serverTime(),
            ]);

            if (! $existing) {
                (new SyncJournal($this->api->client, $actor))->record('connected', 'success', "{$shop['name']} ({$shop['domain']}) terhubung.");
            }

            return $connection;
        });
    }

    /**
     * Pasangkan satu varian Shopify dengan produk ber-SKU sama.
     * Produk yang belum ada di SELARAS dibuat dengan stok awal dari Shopify.
     */
    public function link(ShopifyConnection $connection, string $variantId, User $actor): MarketplaceListing
    {
        $variant = collect($this->api->variants($connection->location_id))->firstWhere('variant_id', $variantId)
            ?? throw new ShopifyException('Varian tidak ditemukan di Shopify.');
        $linkedAt = $this->api->client->serverTime();

        if (! preg_match('/^[A-Z0-9-]{3,30}$/', $variant['sku'])) {
            throw new ShopifyException("{$variant['title']} belum punya SKU yang sah di Shopify (huruf, angka, dan tanda -, 3–30 karakter).");
        }
        if (! $variant['active'] || ! $variant['tracked'] || $variant['available'] === null) {
            throw new ShopifyException("{$variant['title']} harus berstatus aktif dan stoknya dilacak (track quantity) di Shopify.");
        }
        if ($variant['available'] < 0) {
            throw new ShopifyException("Stok {$variant['title']} di Shopify minus. Perbaiki dulu di Shopify.");
        }

        return DB::transaction(function () use ($connection, $variant, $linkedAt, $actor) {
            $product = Product::withTrashed()->where('sku', $variant['sku'])->first();

            if ($product?->trashed()) {
                throw new ShopifyException("SKU {$variant['sku']} ada di arsip SELARAS. Pakai SKU lain di Shopify.");
            }

            if (! $product) {
                $product = Product::create([
                    'sku' => $variant['sku'],
                    'name' => mb_substr($variant['title'], 0, 255),
                    'category' => mb_substr($variant['category'] ?: 'Lainnya', 0, 50),
                    'price' => $variant['price'],
                    'min_stock' => 5,
                ]);
                $this->stock->createInitial($product, $variant['available'], $actor, 'Stok awal dari Shopify');
            }

            $stock = $this->stock->lock($product);
            if ($stock->quantity !== $variant['available']) {
                throw new ShopifyException("Stok {$product->name} berbeda: SELARAS {$stock->quantity}, Shopify {$variant['available']}. Samakan dulu, lalu hubungkan.");
            }

            $listing = MarketplaceListing::firstOrNew(['product_id' => $product->id, 'marketplace_id' => $connection->marketplace_id]);
            if ($listing->exists) {
                throw new ShopifyException("{$product->name} sudah terhubung.");
            }

            $listing->forceFill([
                'synced_qty' => $variant['available'],
                'synced_at' => now(),
                'external_product_id' => $variant['product_id'],
                'external_variant_id' => $variant['variant_id'],
                'external_inventory_item_id' => $variant['inventory_item_id'],
                'external_title' => mb_substr($variant['title'], 0, 255),
                'sync_status' => 'verified',
                'confirmed_qty' => $variant['available'],
                'confirmed_movement_id' => StockMovement::where('product_id', $product->id)->max('id') ?? 0,
                'confirmed_at' => now(),
                'linked_at' => $linkedAt,
            ])->save();

            (new SyncJournal($this->api->client, $actor))->record(
                'linked', 'success', "{$product->sku} dihubungkan ke Shopify dengan stok pembuka {$stock->quantity}.",
                $product, central: $stock->quantity, shopify: $variant['available'],
            );

            return $listing;
        });
    }

    /** Putuskan produk dari Shopify. Stok di kedua sisi tidak berubah. */
    public function unlink(MarketplaceListing $listing, User $actor): void
    {
        DB::transaction(function () use ($listing, $actor) {
            (new SyncJournal($this->api->client, $actor))->record('unlinked', 'warning', "{$listing->product->sku} diputus dari Shopify.", $listing->product);
            $listing->delete();
        });
    }
}
