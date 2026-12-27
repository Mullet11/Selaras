<?php

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Models\StockMovement;
use App\Models\User;

test('restok menambah stok, mencatat movement, dan menandai Shopify menunggu dikirim', function () {
    $admin = User::factory()->role(Role::AdminGudang)->create();
    $product = produkDenganStok(10);
    hubungkanKeShopify($product);
    $versionBefore = $product->stock->version;

    $this->actingAs($admin)
        ->post(route('stock.restock', $product), ['qty' => 15, 'note' => 'Kiriman distributor'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $product->refresh();
    expect($product->stock->quantity)->toBe(25)
        ->and($product->stock->version)->toBe($versionBefore + 1)
        ->and($product->listings->sole()->sync_status)->toBe('pending')
        ->and($product->listings->sole()->synced_qty)->toBe(10); // tetap angka hasil baca, bukan salinan stok pusat

    $movement = StockMovement::where('product_id', $product->id)->where('source', MovementSource::Restock)->sole();
    expect($movement->qty_before)->toBe(10)
        ->and($movement->qty_after)->toBe(25)
        ->and($movement->delta)->toBe(15)
        ->and($movement->user_id)->toBe($admin->id)
        ->and($movement->note)->toBe('Kiriman distributor');
});

test('restok dengan jumlah tidak valid ditolak', function (mixed $qty) {
    $product = produkDenganStok(10);

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->post(route('stock.restock', $product), ['qty' => $qty])
        ->assertSessionHasErrors('qty');

    expect($product->stock->fresh()->quantity)->toBe(10);
})->with([0, -3, 'abc', 10001]);

test('penyesuaian mengubah stok ke nilai baru dengan alasan, dan menandai Shopify menunggu dikirim', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $product = produkDenganStok(20);
    hubungkanKeShopify($product);

    $this->actingAs($owner)
        ->post(route('stock.adjust', $product), ['quantity' => 18, 'reason' => 'Rusak/kedaluwarsa', 'note' => '2 botol bocor'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $product->refresh();
    expect($product->stock->quantity)->toBe(18)
        ->and($product->listings->sole()->sync_status)->toBe('pending');

    $movement = StockMovement::where('product_id', $product->id)->where('source', MovementSource::Adjustment)->sole();
    expect($movement->delta)->toBe(-2)
        ->and($movement->reason)->toBe('Rusak/kedaluwarsa')
        ->and($movement->note)->toBe('2 botol bocor');
});

test('penyesuaian wajib alasan dan keterangan', function (array $data, string $field) {
    $product = produkDenganStok(20);

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->post(route('stock.adjust', $product), $data)
        ->assertSessionHasErrors($field);

    expect($product->stock->fresh()->quantity)->toBe(20)
        ->and(StockMovement::where('product_id', $product->id)->count())->toBe(1);
})->with([
    'tanpa alasan' => [['quantity' => 15, 'note' => 'cek'], 'reason'],
    'alasan di luar daftar' => [['quantity' => 15, 'reason' => 'Iseng', 'note' => 'cek'], 'reason'],
    'tanpa keterangan' => [['quantity' => 15, 'reason' => 'Hilang'], 'note'],
    'stok baru negatif' => [['quantity' => -1, 'reason' => 'Hilang', 'note' => 'cek'], 'quantity'],
    'stok baru sama dengan sekarang' => [['quantity' => 20, 'reason' => 'Salah hitung', 'note' => 'cek'], 'quantity'],
]);

test('staf tidak bisa restok atau penyesuaian, tetapi bisa melihat stok', function () {
    $staf = User::factory()->role(Role::Staf)->create();
    $product = produkDenganStok(10);

    $this->actingAs($staf)->get(route('stock.index'))->assertOk();
    $this->actingAs($staf)->post(route('stock.restock', $product), ['qty' => 5])->assertForbidden();
    $this->actingAs($staf)
        ->post(route('stock.adjust', $product), ['quantity' => 1, 'reason' => 'Hilang', 'note' => 'x'])
        ->assertForbidden();

    expect($product->stock->fresh()->quantity)->toBe(10);
});

test('filter stok menipis dan habis', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    produkDenganStok(50, ['name' => 'Aman', 'min_stock' => 5]);
    produkDenganStok(3, ['name' => 'Menipis', 'min_stock' => 5]);
    produkDenganStok(0, ['name' => 'Habis', 'min_stock' => 5]);

    $this->actingAs($owner)->get(route('stock.index', ['status' => 'menipis']))
        ->assertInertia(fn ($page) => $page->component('Stock/Index')->has('rows.data', 1)->where('rows.data.0.name', 'Menipis'));

    $this->actingAs($owner)->get(route('stock.index', ['status' => 'habis']))
        ->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.name', 'Habis'));

    $this->actingAs($owner)->get(route('stock.index'))
        ->assertInertia(fn ($page) => $page->has('rows.data', 3)->has('rows.data.0.listings', 0));
});

test('filter belum sinkron hanya menampilkan produk terhubung yang belum terbukti sama', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    produkDenganStok(5, ['name' => 'Tidak terhubung']);
    hubungkanKeShopify(produkDenganStok(5, ['name' => 'Cocok']));
    $menunggu = produkDenganStok(5, ['name' => 'Menunggu']);
    hubungkanKeShopify($menunggu);
    $this->actingAs($owner)->post(route('stock.restock', $menunggu), ['qty' => 1]);

    $this->actingAs($owner)->get(route('stock.index', ['status' => 'belum-sinkron']))
        ->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.name', 'Menunggu')->where('rows.data.0.listings.0.sync_status', 'pending'));
});
