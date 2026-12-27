<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Uji konkurensi: proses anak butuh data yang sudah di-commit, jadi tabel dikosongkan, bukan di-rollback
pest()->extend(TestCase::class)
    ->use(\Illuminate\Foundation\Testing\DatabaseTruncation::class)
    ->in('Concurrency');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Toko Shopify uji yang sudah terhubung, tanpa memanggil API. */
function tokoShopify(): \App\Models\ShopifyConnection
{
    config(['services.shopify.domain' => 'toko-uji.myshopify.com']);
    $toko = \App\Models\Marketplace::firstOrCreate(['code' => 'shopify'], ['name' => 'Shopify', 'is_active' => true]);

    return \App\Models\ShopifyConnection::firstOrCreate(['marketplace_id' => $toko->id], [
        'shop_domain' => 'toko-uji.myshopify.com', 'shop_name' => 'Toko Uji', 'currency' => 'IDR',
        'location_id' => 'gid://shopify/Location/1', 'location_name' => 'Gudang', 'cursor_until' => now(),
    ]);
}

/** Produk dengan stok awal lewat StockService. Bawaannya belum terhubung ke toko mana pun. */
function produkDenganStok(int $qty, array $attributes = []): \App\Models\Product
{
    $user = \App\Models\User::factory()->role(\App\Enums\Role::Owner)->create();
    $product = \App\Models\Product::factory()->create($attributes);

    \Illuminate\Support\Facades\DB::transaction(fn () => app(\App\Services\StockService::class)->createInitial($product, $qty, $user));

    return $product->fresh(['stock', 'listings']);
}

/** Pasangkan produk dengan varian Shopify tiruan, seolah stoknya baru saja terbukti sama. */
function hubungkanKeShopify(\App\Models\Product $product): \App\Models\MarketplaceListing
{
    $listing = new \App\Models\MarketplaceListing;
    $qty = $product->stock()->value('quantity');
    $listing->forceFill([
        'product_id' => $product->id, 'marketplace_id' => tokoShopify()->marketplace_id, 'synced_qty' => $qty, 'synced_at' => now(),
        'external_product_id' => "gid://shopify/Product/{$product->id}", 'external_variant_id' => "gid://shopify/ProductVariant/{$product->id}",
        'external_inventory_item_id' => "gid://shopify/InventoryItem/{$product->id}", 'external_title' => $product->name,
        'sync_status' => 'verified', 'confirmed_qty' => $qty, 'confirmed_at' => now(), 'linked_at' => now()->subMinute(),
        'confirmed_movement_id' => \App\Models\StockMovement::where('product_id', $product->id)->max('id') ?? 0,
    ])->save();

    return $listing;
}

/**
 * Pesanan Shopify dalam bentuk yang dikembalikan ShopifyApi, untuk produk yang sudah terhubung.
 *
 * @param  list<array{0: \App\Models\Product, 1: int}>  $items  [produk, jumlah]
 */
function dataPesananShopify(string $code, array $items, bool $cancelled = false): array
{
    return [
        'id' => 'gid://shopify/Order/'.ltrim($code, '#'), 'name' => $code,
        'created_at' => now(), 'updated_at' => now(), 'cancelled_at' => $cancelled ? now() : null,
        'financial_status' => 'PAID', 'fulfillment_status' => 'UNFULFILLED', 'complete' => true,
        'lines' => array_map(fn ($i) => [
            'variant_id' => "gid://shopify/ProductVariant/{$i[0]->id}", 'sku' => $i[0]->sku, 'name' => $i[0]->name,
            'quantity' => $i[1], 'current_quantity' => $cancelled ? 0 : $i[1], 'unit_price' => $i[0]->price,
        ], $items),
    ];
}

/** Masukkan (atau batalkan) pesanan lewat ShopifyOrderImporter yang sama dengan aplikasi. */
function pesananShopify(string $code, array $items, bool $cancelled = false): \App\Models\Order
{
    $journal = new \App\Services\Shopify\SyncJournal(app(\App\Integrations\Shopify\ShopifyClient::class));
    $data = dataPesananShopify($code, $items, $cancelled);
    app(\App\Services\Shopify\ShopifyOrderImporter::class)->import(tokoShopify(), $data, $journal);

    return \App\Models\Order::where('external_id', $data['id'])->sole();
}
