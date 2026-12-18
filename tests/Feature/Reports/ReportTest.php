<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Support\Str;

test('laporan untuk Owner dan Admin Gudang, staf ditolak', function () {
    $this->actingAs(User::factory()->role(Role::Staf)->create())->get(route('reports.index'))->assertForbidden();
    $this->actingAs(User::factory()->role(Role::Staf)->create())->get(route('reports.export'))->assertForbidden();

    $this->actingAs(User::factory()->role(Role::AdminGudang)->create())->get(route('reports.index'))
        ->assertInertia(fn ($page) => $page->component('Reports/Index')->has('types', 2));

    $this->actingAs(User::factory()->role(Role::Owner)->create())->get(route('reports.index'))
        ->assertInertia(fn ($page) => $page->has('types', 3));
});

test('laporan pergerakan stok (isi audit log) khusus Owner', function () {
    $admin = User::factory()->role(Role::AdminGudang)->create();

    $this->actingAs($admin)->get(route('reports.index', ['type' => 'movements']))->assertForbidden();
    $this->actingAs($admin)->get(route('reports.export', ['type' => 'movements']))->assertForbidden();
});

test('laporan penjualan menghitung pesanan selesai per hari dan toko', function () {
    $product = produkDenganStok(20, attributes: ['price' => 5000]);
    $toko = tokoSimulasi()->first();
    $user = User::factory()->create();
    app(OrderService::class)->place($toko, [['product_id' => $product->id, 'qty' => 2]], $user, (string) Str::uuid());
    $batal = app(OrderService::class)->place($toko, [['product_id' => $product->id, 'qty' => 1]], $user, (string) Str::uuid());
    app(OrderService::class)->cancel($batal, $user);

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->get(route('reports.index', ['type' => 'sales']))
        ->assertInertia(fn ($page) => $page->where('total', 1)
            ->where('rows.0.1', $toko->name)
            ->where('rows.0.2', 1)
            ->where('rows.0.3', 2)
            ->where('rows.0.4', 10000));
});

test('ekspor CSV stok: header, BOM, pemisah titik koma, dan aman dari CSV injection', function () {
    produkDenganStok(3, attributes: ['name' => '=HYPERLINK("x")', 'sku' => 'ABC-1', 'price' => 2000, 'min_stock' => 5]);

    $response = $this->actingAs(User::factory()->role(Role::AdminGudang)->create())
        ->get(route('reports.export', ['type' => 'stock']));

    $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $csv = $response->streamedContent();

    expect($csv)->toStartWith("\xEF\xBB\xBFSKU;Produk;Kategori;Stok")
        ->and($csv)->toContain('ABC-1;"\'=HYPERLINK(""x"")";Sembako;3;5;Menipis;2000;6000');
});
