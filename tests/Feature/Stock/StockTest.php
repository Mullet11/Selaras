<?php

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Models\StockMovement;
use App\Models\User;

test('restok menambah stok, mencatat movement, dan menyinkronkan 3 toko', function () {
    $admin = User::factory()->role(Role::AdminGudang)->create();
    $product = produkDenganStok(10);
    $versionBefore = $product->stock->version;

    $this->actingAs($admin)
        ->post(route('stock.restock', $product), ['qty' => 15, 'note' => 'Kiriman distributor'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $product->refresh();
    expect($product->stock->quantity)->toBe(25)
        ->and($product->stock->version)->toBe($versionBefore + 1)
        ->and($product->listings)->toHaveCount(3)
        ->and($product->listings->every(fn ($l) => $l->synced_qty === 25 && $l->synced_at !== null))->toBeTrue();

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

test('penyesuaian mengubah stok ke nilai baru dengan alasan, dan menyinkronkan 3 toko', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $product = produkDenganStok(20);

    $this->actingAs($owner)
        ->post(route('stock.adjust', $product), ['quantity' => 18, 'reason' => 'Rusak/kedaluwarsa', 'note' => '2 botol bocor'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $product->refresh();
    expect($product->stock->quantity)->toBe(18)
        ->and($product->listings->every(fn ($l) => $l->synced_qty === 18))->toBeTrue();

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
    produkDenganStok(50, attributes: ['name' => 'Aman', 'min_stock' => 5]);
    produkDenganStok(3, attributes: ['name' => 'Menipis', 'min_stock' => 5]);
    produkDenganStok(0, attributes: ['name' => 'Habis', 'min_stock' => 5]);

    $this->actingAs($owner)->get(route('stock.index', ['status' => 'menipis']))
        ->assertInertia(fn ($page) => $page->component('Stock/Index')->has('rows.data', 1)->where('rows.data.0.name', 'Menipis'));

    $this->actingAs($owner)->get(route('stock.index', ['status' => 'habis']))
        ->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.name', 'Habis'));

    $this->actingAs($owner)->get(route('stock.index'))
        ->assertInertia(fn ($page) => $page->has('rows.data', 3)->has('rows.data.0.listings', 3));
});
