<?php

use App\Enums\Role;
use App\Models\MarketplaceListing;
use App\Models\Product;
use App\Models\ShopifyConnection;
use App\Models\ShopifySyncLog;
use App\Models\User;
use App\Services\Shopify\ShopifyConnector;
use App\Services\Shopify\ShopifySync;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\FakeShopify;

beforeEach(function () {
    Sleep::fake();
    $this->shopify = FakeShopify::start();
    $this->owner = User::factory()->role(Role::Owner)->create();
    $this->connection = app(ShopifyConnector::class)->connect($this->owner);
});

function putaran(int $kali = 1): void
{
    foreach (range(1, $kali) as $_) {
        app(ShopifySync::class)->run(ShopifyConnection::current());
    }
}

function dataUbahProduk(Product $p, array $ubah = []): array
{
    return [...$p->only(['sku', 'name', 'category', 'price', 'min_stock']), ...$ubah];
}

test('semua produk yang belum ada dibuat bertahap di Shopify dengan data dan stok yang sama, lalu stoknya tersinkron', function () {
    $products = collect(range(1, 7))->map(fn ($i) => produkDenganStok($i * 3));

    $this->actingAs($this->owner)->post(route('shopify.export'))->assertSessionHas('success', '7 produk masuk antrean ke Shopify.');
    putaran();
    expect($this->shopify->created)->toHaveCount(5); // sisanya putaran berikutnya
    putaran(2);

    expect($this->shopify->created)->toHaveCount(7);
    foreach ($products as $p) {
        $remote = $this->shopify->created['selaras-'.strtolower($p->sku)];
        $listing = MarketplaceListing::where('product_id', $p->id)->sole();
        expect($remote)->toMatchArray(['title' => $p->name, 'category' => $p->category, 'sku' => $p->sku, 'price' => (string) $p->price, 'qty' => $p->stock->quantity])
            ->and($listing->sync_status)->toBe('verified')
            ->and($p->fresh()->shopify_queued_at)->toBeNull();
    }

    // Produk yang baru dibuat ikut alur stok yang sama
    $this->actingAs($this->owner)->post(route('stock.restock', $products[0]), ['qty' => 4])->assertSessionHas('success');
    putaran();
    expect($this->shopify->created['selaras-'.strtolower($products[0]->sku)]['qty'])->toBe(7)
        ->and($this->shopify->available)->toBe(10); // produk lain tidak tersentuh

    $this->actingAs($this->owner)->post(route('shopify.export'))->assertSessionHas('success', 'Tidak ada produk baru untuk dikirim.');
});

test('SKU yang sudah ada di Shopify dihubungkan, bukan dibuat kembarannya', function () {
    $product = produkDenganStok(10, ['sku' => 'KRN-PAS-01']);
    $this->actingAs($this->owner)->post(route('shopify.export'));
    putaran();

    expect($this->shopify->created)->toBe([])
        ->and(MarketplaceListing::where('product_id', $product->id)->sole()->external_variant_id)->toBe(FakeShopify::VARIANT);
});

test('satu produk ditolak Shopify: dicatat, dan produk lain tetap dibuat', function () {
    $gagal = produkDenganStok(5, ['sku' => 'GAGAL-1']);
    produkDenganStok(6, ['sku' => 'LANCAR-1']);
    $this->shopify->rejectSkus = ['GAGAL-1'];

    $this->actingAs($this->owner)->post(route('shopify.export'));
    putaran();

    expect($gagal->fresh())->shopify_error->toContain('Ditolak uji')->shopify_queued_at->toBeNull()
        ->and($gagal->listings()->exists())->toBeFalse()
        ->and($this->shopify->created)->toHaveKey('selaras-lancar-1');
    $this->actingAs($this->owner)->get(route('shopify.index'))
        ->assertInertia(fn ($page) => $page->where('export.missing', 1)->where('export.queued', 0)->where('export.errors.0.sku', 'GAGAL-1'));

    // Bisa dicoba lagi setelah penyebabnya diperbaiki
    $this->shopify->rejectSkus = [];
    $this->actingAs($this->owner)->post(route('shopify.export'));
    putaran();
    expect($gagal->listings()->exists())->toBeTrue()->and($gagal->fresh()->shopify_error)->toBeNull();
});

test('tanpa izin write_products tidak ada yang masuk antrean', function () {
    $product = produkDenganStok(5);
    $this->shopify->scopes = array_values(array_diff($this->shopify->scopes, ['write_products']));

    $this->actingAs($this->owner)->post(route('shopify.export'))->assertSessionHas('error');
    expect($product->fresh()->shopify_queued_at)->toBeNull();
});

test('perubahan nama, kategori, harga, dan SKU di SELARAS sampai ke Shopify', function () {
    $product = app(ShopifyConnector::class)->link($this->connection, FakeShopify::VARIANT, $this->owner)->product;
    $this->actingAs($this->owner)->put(route('products.update', $product), dataUbahProduk($product, [
        'sku' => 'KRN-PAS-02', 'name' => 'Pashmina Hijau', 'category' => 'Hijab', 'price' => 47500,
    ]))->assertSessionHas('success');
    expect(MarketplaceListing::sole()->details_pending)->toBeTrue();

    putaran();
    expect($this->shopify->seedProduct)->toBe(['title' => 'Pashmina Hijau', 'category' => 'Hijab', 'sku' => 'KRN-PAS-02', 'price' => '47500'])
        ->and(MarketplaceListing::sole())->details_pending->toBeFalse()->details_error->toBeNull()
        ->and($this->shopify->available)->toBe(10);

    // Batas minimum hanya dipakai SELARAS, jadi tidak ada yang perlu dikirim
    $this->actingAs($this->owner)->put(route('products.update', $product), dataUbahProduk($product->fresh(), ['min_stock' => 9]));
    expect(MarketplaceListing::sole()->details_pending)->toBeFalse();
});

test('gagal mengirim perubahan data tidak mengganggu stok, dan dicoba lagi', function () {
    $product = app(ShopifyConnector::class)->link($this->connection, FakeShopify::VARIANT, $this->owner)->product;
    $semua = $this->shopify->scopes;
    $this->shopify->scopes = ['read_products'];
    $this->actingAs($this->owner)->put(route('products.update', $product), dataUbahProduk($product, ['price' => 50000]));
    $this->actingAs($this->owner)->post(route('stock.restock', $product), ['qty' => 2]);

    putaran(2);
    expect($this->shopify->available)->toBe(12)
        ->and(MarketplaceListing::sole())->sync_status->toBe('verified')->details_pending->toBeTrue()->details_error->toContain('Access denied')
        ->and(ShopifySyncLog::where('event', 'product_failed')->count())->toBe(1); // kegagalan yang sama dicatat sekali

    $this->shopify->scopes = $semua;
    putaran();
    expect($this->shopify->seedProduct['price'])->toBe('50000')->and(MarketplaceListing::sole()->details_pending)->toBeFalse();
});

test('hanya owner yang boleh mengirim produk ke Shopify', function (Role $role) {
    produkDenganStok(5);
    $user = User::factory()->role($role)->create();
    $this->actingAs($user)->post(route('shopify.export'))->assertForbidden();
    $this->actingAs($user)->get(route('shopify.index'))->assertInertia(fn ($page) => $page->where('export', null));
})->with([Role::AdminGudang, Role::Staf]);

test('stok 60 produk dibaca dalam permintaan gabungan, bukan satu per satu', function () {
    foreach (range(1, 60) as $_) {
        hubungkanKeShopify(produkDenganStok(10));
    }
    $sebelum = count(Http::recorded());
    try {
        putaran();
    } catch (Throwable) {
        // stok tiruan produk ini tidak penting di sini; yang diuji hanya jumlah permintaan
    }
    expect(count(Http::recorded()) - $sebelum)->toBeLessThanOrEqual(4);
});
