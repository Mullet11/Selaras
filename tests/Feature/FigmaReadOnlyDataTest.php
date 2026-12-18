<?php

/*
 * Data baca-saja tambahan untuk tampilan sesuai desain Figma:
 * filter Aman, kolom Tayang di, harga di toko, filter Pengguna di audit log,
 * laporan penjualan per produk + ringkasan, panel detail di daftar pesanan, avatar toko di hasil simulasi.
 */

use App\Enums\Role;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Support\Str;

function pesananUntukLaporan(): array
{
    $toko = tokoSimulasi();
    $user = User::factory()->role(Role::Staf)->create();
    $pashmina = produkDenganStok(50, attributes: ['name' => 'Pashmina Ceruty', 'price' => 17500]);
    $gamis = produkDenganStok(50, attributes: ['name' => 'Gamis Rayon', 'price' => 74000]);
    $orders = app(OrderService::class);

    $orders->place($toko[0], [['product_id' => $pashmina->id, 'qty' => 2], ['product_id' => $gamis->id, 'qty' => 1]], $user, (string) Str::uuid());
    $orders->place($toko[1], [['product_id' => $pashmina->id, 'qty' => 3]], $user, (string) Str::uuid());
    $batal = $orders->place($toko[2], [['product_id' => $pashmina->id, 'qty' => 5]], $user, (string) Str::uuid());
    $orders->cancel($batal, $user); // pesanan batal tidak dihitung

    return [$toko, $pashmina, $gamis, $user];
}

test('filter stok Aman hanya menampilkan stok di atas batas minimum', function () {
    produkDenganStok(50, attributes: ['name' => 'Aman', 'min_stock' => 5]);
    produkDenganStok(5, attributes: ['name' => 'Pas batas', 'min_stock' => 5]);
    produkDenganStok(0, attributes: ['name' => 'Habis', 'min_stock' => 5]);

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('stock.index', ['status' => 'aman']))
        ->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.name', 'Aman')->where('filters.status', 'aman'));

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('stock.index', ['status' => 'tidak-ada']))
        ->assertSessionHasErrors('status');
});

test('daftar produk mengirim toko tempat produk tayang dan daftar toko', function () {
    $toko = tokoSimulasi();
    produkDenganStok(10, [$toko[0]->id, $toko[2]->id], ['name' => 'Bros Hijab']);

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('products.index'))
        ->assertInertia(fn ($page) => $page->component('Products/Index')
            ->has('marketplaces', 3)
            ->where('marketplaces.0.code', 'shopee')
            ->where('products.data.0.listed_marketplace_ids', [$toko[0]->id, $toko[2]->id]));
});

test('halaman tambah dan ubah produk ikut mengirim daftar produk untuk tampilan panel', function () {
    $product = produkDenganStok(10, attributes: ['name' => 'Bros Hijab']);
    $owner = User::factory()->role(Role::Owner)->create();

    $this->actingAs($owner)->get(route('products.create'))
        ->assertInertia(fn ($page) => $page->component('Products/Create')->has('products.data', 1)->has('marketplaces', 3)->has('categories'));

    $this->actingAs($owner)->get(route('products.edit', $product))
        ->assertInertia(fn ($page) => $page->component('Products/Edit')->where('product.id', $product->id)->has('products.data', 1));
});

test('marketplace mengirim harga di toko (harga produk)', function () {
    produkDenganStok(12, attributes: ['price' => 17500]);

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('marketplaces.index'))
        ->assertInertia(fn ($page) => $page->where('listings.0.price', 17500));
});

test('audit log: daftar pengguna hanya id dan nama, tanpa email, dan bisa difilter pengguna', function () {
    $owner = User::factory()->role(Role::Owner)->create(['name' => 'Pemilik']);
    $product = produkDenganStok(10); // stok awal dicatat oleh owner lain dari helper
    $this->actingAs($owner)->post(route('stock.restock', $product), ['qty' => 5]);

    $this->actingAs($owner)->get(route('audit.index'))
        ->assertInertia(fn ($page) => $page
            ->has('users', User::count())
            ->has('users.0', fn ($u) => $u->hasAll(['id', 'name'])->missing('email')->missing('role')));

    $this->actingAs($owner)->get(route('audit.index', ['user' => $owner->id]))
        ->assertInertia(fn ($page) => $page->has('movements.data', 1)
            ->where('movements.data.0.user', 'Pemilik')
            ->where('filters.user', (string) $owner->id));

    $this->actingAs($owner)->get(route('audit.index', ['user' => 'abc']))->assertSessionHasErrors('user');
});

test('audit log beserta daftar penggunanya tetap tertutup untuk Admin Gudang dan Staf', function () {
    foreach ([Role::AdminGudang, Role::Staf] as $role) {
        $this->actingAs(User::factory()->role($role)->create())->get(route('audit.index'))->assertForbidden();
    }
});

test('laporan penjualan: ringkasan seluruh rentang dan tabel per produk dari pesanan selesai saja', function () {
    [$toko] = pesananUntukLaporan();

    $this->actingAs(User::factory()->role(Role::AdminGudang)->create())
        ->get(route('reports.index', ['type' => 'sales']))
        ->assertInertia(fn ($page) => $page
            ->where('salesSummary', ['revenue' => 2 * 17500 + 74000 + 3 * 17500, 'orders' => 2, 'units' => 6])
            ->where('productSales.headers', ['Produk', 'Shopee', 'Tokopedia', 'TikTok Shop', 'Total terjual', 'Nilai penjualan (Rp)'])
            ->has('productSales.rows', 2)
            // Urut dari nilai penjualan terbesar: Pashmina 5 × 17.500 = 87.500 > Gamis 74.000
            ->where('productSales.rows.0', ['Pashmina Ceruty', 2, 3, 0, 5, 87500])
            ->where('productSales.rows.1', ['Gamis Rayon', 1, 0, 0, 1, 74000]));
});

test('laporan selain penjualan tidak mengirim ringkasan dan tabel per produk', function () {
    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->get(route('reports.index', ['type' => 'stock']))
        ->assertInertia(fn ($page) => $page->where('salesSummary', null)->where('productSales', null));
});

test('ekspor CSV penjualan per produk', function () {
    pesananUntukLaporan();

    $response = $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->get(route('reports.export', ['type' => 'sales', 'group' => 'product']));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('selaras-sales-produk-');
    $csv = $response->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBFProduk;Shopee;Tokopedia;\"TikTok Shop\";\"Total terjual\";\"Nilai penjualan (Rp)\"")
        ->and($csv)->toContain('"Pashmina Ceruty";2;3;0;5;87500');

    // Bawaan tetap per hari × toko
    $default = $this->actingAs(User::factory()->role(Role::Owner)->create())->get(route('reports.export', ['type' => 'sales']));
    expect($default->streamedContent())->toContain('Tanggal;Toko');

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->get(route('reports.export', ['type' => 'sales', 'group' => 'x']))
        ->assertSessionHasErrors('group');
});

test('daftar pesanan mengirim detail pesanan terpilih (bawaan baris pertama) dengan hak aksi sesuai peran', function () {
    $toko = tokoSimulasi();
    $product = produkDenganStok(20);
    $user = User::factory()->role(Role::Staf)->create();
    $first = app(OrderService::class)->place($toko[0], [['product_id' => $product->id, 'qty' => 1]], $user, (string) Str::uuid());
    $latest = app(OrderService::class)->place($toko[1], [['product_id' => $product->id, 'qty' => 2]], $user, (string) Str::uuid());

    $this->actingAs($user)->get(route('orders.index'))
        ->assertInertia(fn ($page) => $page->component('Orders/Index')
            ->where('selected.order.id', $latest->id)
            ->where('selected.can.cancel', false)
            ->has('selected.order.items', 1)
            ->has('selected.movements', 1));

    $this->actingAs(User::factory()->role(Role::AdminGudang)->create())
        ->get(route('orders.index', ['selected' => $first->id]))
        ->assertInertia(fn ($page) => $page->where('selected.order.id', $first->id)->where('selected.can.cancel', true));

    // Pesanan yang tidak ada → panel kosong, bukan error
    $this->actingAs($user)->get(route('orders.index', ['selected' => 999999]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('selected', null));
});

test('daftar pesanan kosong tidak mengirim detail', function () {
    tokoSimulasi();

    $this->actingAs(User::factory()->role(Role::Staf)->create())->get(route('orders.index'))
        ->assertInertia(fn ($page) => $page->where('selected', null));
});

test('hasil simulasi menyimpan kode toko dan nomor pesanan untuk avatar', function () {
    $staf = User::factory()->role(Role::Staf)->create();
    $product = produkDenganStok(1);
    $toko = tokoSimulasi()->firstWhere('code', 'tokopedia');

    foreach ([1, 1] as $qty) { // pesanan kedua ditolak karena stok habis
        $this->actingAs($staf)->post(route('simulation.store'), [
            'marketplace_id' => $toko->id,
            'items' => [['product_id' => $product->id, 'qty' => $qty]],
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    $this->actingAs($staf)->get(route('simulation.index'))
        ->assertInertia(fn ($page) => $page
            ->where('results.0.ok', false)
            ->where('results.0.marketplace_code', 'tokopedia')
            ->where('results.0.order_code', null)
            ->where('results.1.ok', true)
            ->where('results.1.marketplace_code', 'tokopedia')
            ->where('results.1.order_code', fn ($code) => str_starts_with($code, 'SIM-')));
});
