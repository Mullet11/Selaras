<?php

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Integritas data di level database (tech.md §11.2 "Integritas DB")

/**
 * Jalankan query di dalam savepoint. PostgreSQL membatalkan seluruh transaksi uji setelah error,
 * jadi query yang memang diharapkan gagal dibungkus agar test bisa lanjut memeriksa data.
 */
function dalamSavepoint(Closure $query): mixed
{
    return DB::transaction($query);
}

/** Produk + baris stok langsung di DB, sengaja tanpa StockService (yang diuji di sini constraint-nya). */
function produkMentah(int $quantity = 3): Product
{
    $product = Product::factory()->create();
    $product->stock()->create(['quantity' => $quantity]);

    return $product;
}

test('stok tidak bisa dibuat negatif oleh CHECK constraint', function () {
    $product = produkMentah();

    expect(fn () => dalamSavepoint(fn () => DB::table('stock')->where('product_id', $product->id)->update(['quantity' => -1])))
        ->toThrow(QueryException::class, 'stock_qty_nonnegative');

    expect($product->stock()->value('quantity'))->toBe(3);
});

describe('audit log stock_movements append-only', function () {
    beforeEach(function () {
        $product = produkMentah();
        $user = User::factory()->role(Role::Owner)->create();

        $this->movement = StockMovement::create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'source' => MovementSource::Initial,
            'qty_before' => 0,
            'qty_after' => 3,
            'delta' => 3,
        ]);
    });

    test('DELETE ditolak oleh trigger database', function () {
        expect(fn () => dalamSavepoint(fn () => DB::table('stock_movements')->where('id', $this->movement->id)->delete()))
            ->toThrow(QueryException::class, 'append-only');

        expect(StockMovement::count())->toBe(1);
    });

    test('UPDATE ditolak oleh trigger database', function () {
        expect(fn () => dalamSavepoint(fn () => DB::table('stock_movements')->where('id', $this->movement->id)->update(['qty_after' => 99])))
            ->toThrow(QueryException::class, 'append-only');
    });

    test('model juga menolak update dan delete', function () {
        expect(fn () => $this->movement->update(['note' => 'ubah']))->toThrow(LogicException::class);
        expect(fn () => $this->movement->delete())->toThrow(LogicException::class);
    });
});

test('penyesuaian stok tanpa alasan ditolak database', function () {
    $product = produkMentah();
    $user = User::factory()->create();

    expect(fn () => dalamSavepoint(fn () => DB::table('stock_movements')->insert([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'source' => 'adjustment',
        'qty_before' => 3,
        'qty_after' => 1,
        'delta' => -2,
    ])))->toThrow(QueryException::class, 'adjustment_needs_reason');
});

test('delta harus sama dengan qty_after - qty_before', function () {
    $product = produkMentah();
    $user = User::factory()->create();

    expect(fn () => dalamSavepoint(fn () => DB::table('stock_movements')->insert([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'source' => 'restock',
        'qty_before' => 3,
        'qty_after' => 10,
        'delta' => 5,
    ])))->toThrow(QueryException::class, 'movement_delta_consistent');
});

test('role pengguna di luar daftar ditolak database', function () {
    $user = User::factory()->create();

    expect(fn () => dalamSavepoint(fn () => DB::table('users')->where('id', $user->id)->update(['role' => 'superadmin'])))
        ->toThrow(QueryException::class, 'users_role_valid');
});

test('role tidak bisa diisi lewat mass assignment', function () {
    $user = User::factory()->create();
    $user->fill(['role' => 'owner', 'name' => 'Nama baru'])->save();

    expect($user->fresh()->role)->toBe(Role::Staf)
        ->and($user->fresh()->name)->toBe('Nama baru');
});
