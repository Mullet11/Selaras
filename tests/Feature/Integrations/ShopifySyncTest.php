<?php

use App\Enums\MovementSource;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Integrations\Shopify\ShopifyException;
use App\Models\MarketplaceListing;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShopifyConnection;
use App\Models\ShopifySyncLog;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Shopify\ShopifyConnector;
use App\Services\Shopify\ShopifySync;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\FakeShopify;

beforeEach(function () {
    Sleep::fake();
    $this->shopify = FakeShopify::start();
    $this->owner = User::factory()->role(Role::Owner)->create();
});

/** Hubungkan toko dan produk uji berstok 10, seperti langkah pertama Owner. */
function hubungkanProduk(object $test): Product
{
    $connector = app(ShopifyConnector::class);
    $connection = $connector->connect($test->owner);

    return $connector->link($connection, FakeShopify::VARIANT, $test->owner)->product;
}

function sinkron(?User $actor = null): array
{
    return app(ShopifySync::class)->run(ShopifyConnection::current(), $actor);
}

function stokPusat(Product $product): int
{
    return Stock::where('product_id', $product->id)->value('quantity');
}

test('alur demo: 10, pesan 3 jadi 7, tarik ulang tetap 7, batal kembali 10, restok 2 jadi 12 di dua sisi', function () {
    $product = hubungkanProduk($this);
    expect(stokPusat($product))->toBe(10)->and($product->price)->toBe(45000);

    $this->shopify->placeOrder('#1001', 3);
    expect(sinkron()['imported'])->toBe(1)
        ->and(stokPusat($product))->toBe(7);

    $order = Order::where('code', '#1001')->sole();
    expect($order->status)->toBe(OrderStatus::Completed)->and($order->total)->toBe(135000);

    // Tarik ulang tiga kali: tidak ada potongan kedua, dan tidak ada stok yang dikirim
    foreach (range(1, 3) as $_) {
        expect(sinkron()['unchanged'])->toBe(1);
    }
    expect(stokPusat($product))->toBe(7)
        ->and($this->shopify->available)->toBe(7)
        ->and($this->shopify->writes)->toBe([]);

    $this->shopify->cancelOrder('#1001');
    expect(sinkron()['cancelled'])->toBe(1);
    sinkron();
    expect(stokPusat($product))->toBe(10)
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($this->shopify->writes)->toBe([]);

    $this->actingAs($this->owner)->post(route('stock.restock', $product), ['qty' => 2])->assertSessionHas('success');
    expect(MarketplaceListing::where('product_id', $product->id)->whereNotNull('external_variant_id')->sole()->sync_status)->toBe('pending');

    sinkron();
    sinkron();
    $listing = MarketplaceListing::where('product_id', $product->id)->whereNotNull('external_variant_id')->sole();
    expect(stokPusat($product))->toBe(12)
        ->and($this->shopify->available)->toBe(12)
        ->and($this->shopify->writes)->toBe([['from' => 10, 'to' => 12]])
        ->and($listing->sync_status)->toBe('verified')
        ->and($listing->synced_qty)->toBe(12);

    // Setelah stok awal, tepat tiga mutasi: pesanan, batal, restok
    expect(StockMovement::where('product_id', $product->id)->orderBy('id')->pluck('delta')->all())->toBe([10, -3, 3, 2]);
});

test('restok bersamaan dengan pesanan baru tetap dihitung benar', function () {
    $product = hubungkanProduk($this);
    $this->shopify->placeOrder('#1001', 3);
    app(StockService::class)->restock($product, 5, $this->owner);

    sinkron();

    expect(stokPusat($product))->toBe(12)
        ->and($this->shopify->available)->toBe(12)
        ->and($this->shopify->writes)->toBe([['from' => 7, 'to' => 12]]);
});

test('perubahan manual di Shopify tidak pernah ditimpa, tetapi menjadi konflik', function () {
    $product = hubungkanProduk($this);
    $this->shopify->available = 4;
    app(StockService::class)->restock($product, 1, $this->owner);

    sinkron();
    $listing = MarketplaceListing::sole();
    expect($listing->sync_status)->toBe('checking')->and($this->shopify->writes)->toBe([]);

    $this->travel(61)->seconds();
    sinkron();
    expect($listing->fresh()->sync_status)->toBe('conflict')->and($this->shopify->writes)->toBe([]);

    // Owner memilih angka Shopify
    $this->actingAs($this->owner)->post(route('shopify.resolve', $listing), ['source' => 'shopify'])->assertSessionHas('success');
    expect(stokPusat($product))->toBe(4)->and($listing->fresh()->sync_status)->toBe('verified');
});

test('owner bisa menyelesaikan konflik dengan mengirim angka SELARAS', function () {
    $product = hubungkanProduk($this);
    $this->shopify->available = 4;
    sinkron();
    $this->travel(61)->seconds();
    sinkron();

    $this->actingAs($this->owner)->post(route('shopify.resolve', MarketplaceListing::sole()), ['source' => 'selaras'])->assertSessionHas('success');

    expect($this->shopify->available)->toBe(10)->and(stokPusat($product))->toBe(10);
});

test('pesanan yang belum muncul di daftar hanya membuat status memeriksa, lalu pulih sendiri', function () {
    $product = hubungkanProduk($this);
    $this->shopify->placeOrder('#1001', 3, visible: false);
    sinkron();
    expect(MarketplaceListing::sole()->sync_status)->toBe('checking')->and($this->shopify->writes)->toBe([]);

    $this->shopify->showOrders();
    sinkron();
    expect(MarketplaceListing::sole()->sync_status)->toBe('verified')->and(stokPusat($product))->toBe(7);
});

test('pesanan yang sudah batal saat pertama terlihat tidak menambah stok', function () {
    $product = hubungkanProduk($this);
    $this->shopify->placeOrder('#1001', 3);
    $this->shopify->cancelOrder('#1001');
    sinkron();
    sinkron();

    expect(stokPusat($product))->toBe(10)
        ->and(Order::sole()->status)->toBe(OrderStatus::Cancelled)
        ->and(StockMovement::whereIn('source', [MovementSource::Order, MovementSource::Cancel])->count())->toBe(0);
});

test('stok kurang: pesanan ditandai perlu ditinjau, stok tidak minus, lalu masuk setelah stok cukup', function () {
    $product = hubungkanProduk($this);
    app(StockService::class)->adjust($product, 1, 'Hilang', 'uji', $this->owner);
    $this->shopify->placeOrder('#1001', 3);
    sinkron();
    sinkron();

    $order = Order::sole();
    expect($order->status)->toBe(OrderStatus::NeedsReview)
        ->and($order->review_note)->toContain('stok SELARAS kurang')
        ->and(stokPusat($product))->toBe(1)
        ->and(ShopifySyncLog::where('event', 'order_review')->count())->toBe(1);

    app(StockService::class)->restock($product, 9, $this->owner);
    sinkron();
    expect($order->fresh()->status)->toBe(OrderStatus::Completed)->and(stokPusat($product))->toBe(7);
});

test('refund sebagian tidak ditebak, tetapi ditandai perlu ditinjau', function () {
    $product = hubungkanProduk($this);
    $this->shopify->placeOrder('#1001', 3);
    sinkron();
    $this->shopify->changeOrder('#1001', currentQuantity: 2);
    sinkron();

    expect(Order::sole()->status)->toBe(OrderStatus::NeedsReview)->and(stokPusat($product))->toBe(7);
});

test('pesanan sebelum produk dihubungkan tidak memotong stok lagi', function () {
    $this->shopify->placeOrder('#1000', 2, createdAt: now()->subHour()); // stok Shopify kini 8
    $product = hubungkanProduk($this);
    $this->shopify->changeOrder('#1000');
    expect(sinkron()['skipped'])->toBe(1)->and(stokPusat($product))->toBe(8);
});

test('halaman kedua gagal: penanda waktu tidak maju dan tarikan berikutnya tidak menggandakan', function () {
    $product = hubungkanProduk($this);
    $cursor = ShopifyConnection::current()->cursor_until->toIso8601String();
    $this->shopify->placeOrder('#1001', 1);
    $this->shopify->placeOrder('#1002', 1);
    $this->shopify->pageSize = 1;
    $this->shopify->failOnPage = 2;
    $this->travel(5)->minutes();

    expect(fn () => sinkron())->toThrow(ShopifyException::class);
    expect(ShopifyConnection::current()->cursor_until->toIso8601String())->toBe($cursor)
        ->and(ShopifyConnection::current()->last_error)->not->toBeNull();

    $this->shopify->failOnPage = null;
    expect(sinkron()['imported'])->toBe(2)
        ->and(stokPusat($product))->toBe(8)
        ->and(ShopifyConnection::current()->last_error)->toBeNull();
});

test('HTTP 200 berisi userErrors tidak dianggap berhasil', function () {
    $product = hubungkanProduk($this);
    app(StockService::class)->restock($product, 2, $this->owner);
    $this->shopify->rejectWrites = true;

    expect(fn () => sinkron())->toThrow(ShopifyException::class);
    expect(MarketplaceListing::sole()->sync_status)->toBe('error')
        ->and(ShopifySyncLog::where('event', 'stock_verified')->count())->toBe(0);
});

test('tulis diterima tetapi angka di Shopify belum berubah: tidak diberi status tersinkron', function () {
    $product = hubungkanProduk($this);
    app(StockService::class)->restock($product, 2, $this->owner);
    $this->shopify->ignoreWrites = true;
    sinkron();

    expect(MarketplaceListing::sole()->sync_status)->toBe('checking')
        ->and(MarketplaceListing::sole()->synced_qty)->toBe(10);
});

test('produk dengan stok berbeda ditolak saat dihubungkan', function () {
    $product = produkDenganStok(9, ['sku' => 'KRN-PAS-01']);
    $connector = app(ShopifyConnector::class);
    $connection = $connector->connect($this->owner);

    expect(fn () => $connector->link($connection, FakeShopify::VARIANT, $this->owner))->toThrow(ShopifyException::class, 'berbeda');
    expect(stokPusat($product))->toBe(9)->and($this->shopify->writes)->toBe([]);
});

test('token kedaluwarsa diperbarui satu kali secara otomatis', function () {
    hubungkanProduk($this);
    $this->shopify->revokeToken();
    sinkron();
    expect($this->shopify->tokensIssued)->toBe(2);
});

test('hak akses: staf hanya melihat, admin gudang boleh menarik, hanya owner yang mengelola', function () {
    hubungkanProduk($this);
    $listing = MarketplaceListing::sole();
    $staf = User::factory()->role(Role::Staf)->create();
    $gudang = User::factory()->role(Role::AdminGudang)->create();

    $this->actingAs($staf)->get(route('shopify.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('listings', 1)->where('logs', null)->missing('catalog')->where('can.sync', false));
    $this->actingAs($staf)->post(route('shopify.run'))->assertForbidden();

    $this->actingAs($gudang)->post(route('shopify.run'))->assertSessionHas('success');
    foreach ([$staf, $gudang] as $user) {
        $this->actingAs($user)->post(route('shopify.connect'))->assertForbidden();
        $this->actingAs($user)->post(route('shopify.link'), ['variant_id' => FakeShopify::VARIANT])->assertForbidden();
        $this->actingAs($user)->delete(route('shopify.unlink', $listing))->assertForbidden();
        $this->actingAs($user)->post(route('shopify.resolve', $listing), ['source' => 'selaras'])->assertForbidden();
    }
});

test('rahasia dan token tidak pernah sampai ke browser atau riwayat', function () {
    hubungkanProduk($this);
    $html = $this->actingAs($this->owner)->get(route('shopify.index'))->getContent();
    $logs = ShopifySyncLog::all()->toJson();

    foreach ([FakeShopify::SECRET, 'token-uji'] as $secret) {
        expect($html)->not->toContain($secret)->and($logs)->not->toContain($secret);
    }
});

test('membuka halaman status tidak memanggil Shopify', function () {
    hubungkanProduk($this);
    $calls = Http::recorded()->count();
    $this->actingAs($this->owner)->get(route('shopify.index'))->assertOk();
    expect(Http::recorded()->count())->toBe($calls);
});

test('akun internal tidak tampil di daftar pengguna dan tidak bisa diubah', function () {
    $system = User::shopifySync();
    $this->actingAs($this->owner)->get(route('users.index'))
        ->assertInertia(fn ($page) => $page->where('users', fn ($users) => collect($users)->doesntContain('id', $system->id)));
    $this->actingAs($this->owner)->patch(route('users.activate', $system))->assertForbidden();
    expect($system->fresh()->is_active)->toBeFalse();
});

test('kunci sinkron menahan proses lain dan langsung lepas saat pemegangnya mati', function () {
    hubungkanProduk($this);

    // Sambungan database kedua berperan sebagai pemantau yang sedang di tengah putaran
    config(['database.connections.lain' => config('database.connections.pgsql')]);
    $kunci = (new ReflectionClassConstant(ShopifySync::class, 'LOCK'))->getValue();
    DB::connection('lain')->scalar('select pg_try_advisory_lock(?)', [$kunci]);
    expect(fn () => sinkron())->toThrow(ShopifyException::class, 'Sinkronisasi lain masih berjalan');

    DB::purge('lain'); // proses mati tanpa sempat melepas kunci
    expect(sinkron())->toBeArray();
});
