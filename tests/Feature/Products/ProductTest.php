<?php

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;

function dataProduk(array $override = []): array
{
    return array_merge([
        'sku' => 'PSM-CRT-180',
        'name' => 'Pashmina Ceruty Babydoll 180x70',
        'category' => 'Hijab',
        'price' => 38000,
        'min_stock' => 10,
        'initial_stock' => 40,
        'marketplaces' => tokoSimulasi()->pluck('id')->all(),
    ], $override);
}

test('admin gudang bisa menambah produk dengan stok awal dan listing di tiga toko', function () {
    $admin = User::factory()->role(Role::AdminGudang)->create();

    $this->actingAs($admin)
        ->post(route('products.store'), dataProduk(['sku' => 'psm-crt-180']))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('success');

    $product = Product::where('sku', 'PSM-CRT-180')->firstOrFail(); // SKU dijadikan huruf besar
    expect($product->stock->quantity)->toBe(40)
        ->and($product->listings)->toHaveCount(3)
        ->and($product->listings->every(fn ($l) => $l->is_listed && $l->synced_qty === 40))->toBeTrue();

    $movement = StockMovement::where('product_id', $product->id)->sole();
    expect($movement->source)->toBe(MovementSource::Initial)
        ->and($movement->qty_after)->toBe(40)
        ->and($movement->user_id)->toBe($admin->id);
});

test('produk yang tidak dicentang di satu toko tidak tayang di toko itu', function () {
    $toko = tokoSimulasi();
    $owner = User::factory()->role(Role::Owner)->create();

    $this->actingAs($owner)->post(route('products.store'), dataProduk(['marketplaces' => [$toko[0]->id]]));

    $listings = Product::where('sku', 'PSM-CRT-180')->firstOrFail()->listings->keyBy('marketplace_id');
    expect($listings[$toko[0]->id]->is_listed)->toBeTrue()
        ->and($listings[$toko[1]->id]->is_listed)->toBeFalse()
        ->and($listings[$toko[2]->id]->is_listed)->toBeFalse();
});

test('validasi produk', function (array $override, string $field) {
    $owner = User::factory()->role(Role::Owner)->create();

    $this->actingAs($owner)
        ->post(route('products.store'), dataProduk($override))
        ->assertSessionHasErrors($field);

    expect(Product::count())->toBe(0);
})->with([
    'SKU terlalu pendek' => [['sku' => 'AB'], 'sku'],
    'SKU berisi spasi' => [['sku' => 'PSM CRT'], 'sku'],
    'SKU berisi simbol' => [['sku' => 'PSM_CRT!'], 'sku'],
    'nama kosong' => [['name' => ''], 'name'],
    'harga negatif' => [['price' => -1], 'price'],
    'harga pecahan' => [['price' => 1000.5], 'price'],
    'stok minimum negatif' => [['min_stock' => -1], 'min_stock'],
    'stok awal negatif' => [['initial_stock' => -5], 'initial_stock'],
    'toko tidak dikenal' => [['marketplaces' => [9999]], 'marketplaces.0'],
]);

test('SKU harus unik, termasuk terhadap produk yang sudah diarsipkan', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $archived = Product::factory()->create(['sku' => 'PSM-CRT-180']);
    $archived->delete();

    $this->actingAs($owner)
        ->post(route('products.store'), dataProduk())
        ->assertSessionHasErrors('sku');
});

test('staf tidak bisa menambah, mengubah, atau mengarsipkan produk', function () {
    $staf = User::factory()->role(Role::Staf)->create();
    $product = produkDenganStok(10);

    $this->actingAs($staf)->get(route('products.index'))->assertOk();
    $this->actingAs($staf)->get(route('products.create'))->assertForbidden();
    $this->actingAs($staf)->post(route('products.store'), dataProduk())->assertForbidden();
    $this->actingAs($staf)->get(route('products.edit', $product))->assertForbidden();
    $this->actingAs($staf)->put(route('products.update', $product), dataProduk())->assertForbidden();
    $this->actingAs($staf)->delete(route('products.destroy', $product))->assertForbidden();
});

test('admin gudang tidak bisa mengarsipkan produk, owner bisa (soft delete)', function () {
    $product = produkDenganStok(10);

    $this->actingAs(User::factory()->role(Role::AdminGudang)->create())
        ->delete(route('products.destroy', $product))
        ->assertForbidden();

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->delete(route('products.destroy', $product))
        ->assertRedirect(route('products.index'));

    expect(Product::find($product->id))->toBeNull()
        ->and(Product::withTrashed()->find($product->id)->trashed())->toBeTrue();
});

test('form ubah tidak bisa mengubah stok', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $product = produkDenganStok(25);

    $this->actingAs($owner)
        ->put(route('products.update', $product), dataProduk([
            'sku' => $product->sku,
            'name' => 'Nama Baru',
            'initial_stock' => 999,
            'quantity' => 999,
        ]))
        ->assertRedirect(route('products.index'));

    $product->refresh();
    expect($product->name)->toBe('Nama Baru')
        ->and($product->stock->quantity)->toBe(25)
        ->and(StockMovement::where('product_id', $product->id)->count())->toBe(1);
});

test('daftar produk bisa dicari dan difilter kategori', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    produkDenganStok(5, attributes: ['name' => 'Pashmina Ceruty Babydoll', 'category' => 'Hijab']);
    produkDenganStok(5, attributes: ['name' => 'Emina Sun Battle SPF30', 'category' => 'Skincare']);

    $this->actingAs($owner)
        ->get(route('products.index', ['q' => 'pashmina']))
        ->assertInertia(fn ($page) => $page->component('Products/Index')->has('products.data', 1)->where('products.data.0.name', 'Pashmina Ceruty Babydoll'));

    $this->actingAs($owner)
        ->get(route('products.index', ['category' => 'Skincare']))
        ->assertInertia(fn ($page) => $page->has('products.data', 1)->where('products.data.0.name', 'Emina Sun Battle SPF30'));
});
