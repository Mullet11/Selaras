<?php

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;

// Aturan policy yang belum punya halaman (diuji langsung)

test('Owner tidak bisa menonaktifkan atau mengubah peran dirinya sendiri', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $staf = User::factory()->role(Role::Staf)->create();

    expect($owner->can('deactivate', $owner))->toBeFalse()
        ->and($owner->can('changeRole', $owner))->toBeFalse()
        ->and($owner->can('deactivate', $staf))->toBeTrue()
        ->and($owner->can('changeRole', $staf))->toBeTrue();
});

test('hanya Owner yang boleh mengarsipkan produk', function () {
    $product = Product::factory()->create();

    expect(User::factory()->role(Role::Owner)->create()->can('delete', $product))->toBeTrue()
        ->and(User::factory()->role(Role::AdminGudang)->create()->can('delete', $product))->toBeFalse()
        ->and(User::factory()->role(Role::Staf)->create()->can('delete', $product))->toBeFalse();
});

test('tidak ada peran yang boleh mengubah atau menghapus audit log', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $product = Product::factory()->create();
    $movement = StockMovement::create([
        'product_id' => $product->id, 'user_id' => $owner->id, 'source' => MovementSource::Initial,
        'qty_before' => 0, 'qty_after' => 1, 'delta' => 1,
    ]);

    expect($owner->can('update', $movement))->toBeFalse()
        ->and($owner->can('delete', $movement))->toBeFalse();
});
