<?php

/*
 * Data baca-saja tambahan untuk tampilan sesuai desain Figma:
 * filter Aman, kolom Terhubung ke, filter Pengguna di audit log,
 * laporan penjualan per produk + ringkasan, dan panel detail di daftar pesanan.
 */

use App\Enums\Role;
use App\Models\User;

function pesananUntukLaporan(): void
{
    $pashmina = produkDenganStok(50, ['name' => 'Pashmina Ceruty', 'price' => 17500]);
    $gamis = produkDenganStok(50, ['name' => 'Gamis Rayon', 'price' => 74000]);
    hubungkanKeShopify($pashmina);
    hubungkanKeShopify($gamis);

    pesananShopify('#1001', [[$pashmina, 2], [$gamis, 1]]);
    pesananShopify('#1002', [[$pashmina, 3]]);
    pesananShopify('#1003', [[$pashmina, 5]]);
    pesananShopify('#1003', [[$pashmina, 5]], cancelled: true); // pesanan batal tidak dihitung
}

test('filter stok Aman hanya menampilkan stok di atas batas minimum', function () {
    produkDenganStok(50, ['name' => 'Aman', 'min_stock' => 5]);
    produkDenganStok(5, ['name' => 'Pas batas', 'min_stock' => 5]);
    produkDenganStok(0, ['name' => 'Habis', 'min_stock' => 5]);

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('stock.index', ['status' => 'aman']))
        ->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.name', 'Aman')->where('filters.status', 'aman'));

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('stock.index', ['status' => 'tidak-ada']))
        ->assertSessionHasErrors('status');
});

test('daftar produk mengirim toko yang terhubung', function () {
    $listing = hubungkanKeShopify(produkDenganStok(10, ['name' => 'A Terhubung']));
    produkDenganStok(10, ['name' => 'B Belum']);

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('products.index'))
        ->assertInertia(fn ($page) => $page->component('Products/Index')
            ->has('marketplaces', 1)
            ->where('marketplaces.0.code', 'shopify')
            ->where('products.data.0.linked_marketplace_ids', [$listing->marketplace_id])
            ->where('products.data.1.linked_marketplace_ids', []));
});

test('halaman tambah dan ubah produk ikut mengirim daftar produk untuk tampilan panel', function () {
    $product = produkDenganStok(10, ['name' => 'Bros Hijab']);
    $owner = User::factory()->role(Role::Owner)->create();

    $this->actingAs($owner)->get(route('products.create'))
        ->assertInertia(fn ($page) => $page->component('Products/Create')->has('products.data', 1)->has('categories'));

    $this->actingAs($owner)->get(route('products.edit', $product))
        ->assertInertia(fn ($page) => $page->component('Products/Edit')->where('product.id', $product->id)->has('products.data', 1));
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
    pesananUntukLaporan();

    $this->actingAs(User::factory()->role(Role::AdminGudang)->create())
        ->get(route('reports.index', ['type' => 'sales']))
        ->assertInertia(fn ($page) => $page
            ->where('salesSummary', ['revenue' => 2 * 17500 + 74000 + 3 * 17500, 'orders' => 2, 'units' => 6])
            ->where('productSales.headers', ['Produk', 'Shopify', 'Total terjual', 'Nilai penjualan (Rp)'])
            ->has('productSales.rows', 2)
            // Urut dari nilai penjualan terbesar: Pashmina 5 × 17.500 = 87.500 > Gamis 74.000
            ->where('productSales.rows.0', ['Pashmina Ceruty', 5, 5, 87500])
            ->where('productSales.rows.1', ['Gamis Rayon', 1, 1, 74000]));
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
    expect($csv)->toStartWith("\xEF\xBB\xBFProduk;Shopify;\"Total terjual\";\"Nilai penjualan (Rp)\"")
        ->and($csv)->toContain('"Pashmina Ceruty";5;5;87500');

    // Bawaan tetap per hari × toko
    $default = $this->actingAs(User::factory()->role(Role::Owner)->create())->get(route('reports.export', ['type' => 'sales']));
    expect($default->streamedContent())->toContain('Tanggal;Toko');

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->get(route('reports.export', ['type' => 'sales', 'group' => 'x']))
        ->assertSessionHasErrors('group');
});

test('daftar pesanan mengirim detail pesanan terpilih (bawaan baris pertama)', function () {
    $product = produkDenganStok(20);
    hubungkanKeShopify($product);
    $user = User::factory()->role(Role::Staf)->create();
    $first = pesananShopify('#1001', [[$product, 1]]);
    $latest = pesananShopify('#1002', [[$product, 2]]);

    $this->actingAs($user)->get(route('orders.index'))
        ->assertInertia(fn ($page) => $page->component('Orders/Index')
            ->where('selected.order.id', $latest->id)
            ->where('selected.order.external_status', 'Dibayar, belum dikirim')
            ->has('selected.order.items', 1)
            ->has('selected.movements', 1));

    $this->actingAs(User::factory()->role(Role::AdminGudang)->create())
        ->get(route('orders.index', ['selected' => $first->id]))
        ->assertInertia(fn ($page) => $page->where('selected.order.id', $first->id));

    // Pesanan yang tidak ada → panel kosong, bukan error
    $this->actingAs($user)->get(route('orders.index', ['selected' => 999999]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('selected', null));
});

test('daftar pesanan kosong tidak mengirim detail', function () {
    $this->actingAs(User::factory()->role(Role::Staf)->create())->get(route('orders.index'))
        ->assertInertia(fn ($page) => $page->where('selected', null));
});
