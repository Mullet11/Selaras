<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
| Semua halaman aplikasi butuh login dan akun aktif (tech.md §10).
| Halaman modul masih "Segera hadir" (Fase 4); isinya dibangun di Fase 5.
| Izin dicek di server lewat middleware `can:` (Policy/Gate), bukan hanya di menu.
*/
Route::middleware(['auth', 'active'])->group(function () {
    Route::inertia('/', 'Dashboard')->name('dashboard');

    Route::inertia('/products', 'ComingSoon', ['title' => 'Produk'])
        ->middleware('can:viewAny,'.Product::class)->name('products.index');
    Route::inertia('/products/create', 'ComingSoon', ['title' => 'Tambah produk'])
        ->middleware('can:create,'.Product::class)->name('products.create');

    Route::inertia('/stock', 'ComingSoon', ['title' => 'Stok Pusat'])
        ->middleware('can:viewAny,'.Stock::class)->name('stock.index');

    Route::inertia('/marketplaces', 'ComingSoon', ['title' => 'Marketplace'])
        ->middleware('throttle:60,1')->name('marketplaces.index');

    Route::inertia('/simulation', 'ComingSoon', ['title' => 'Simulasi Pesanan'])
        ->middleware('can:create,'.Order::class)->name('simulation.index');

    Route::inertia('/orders', 'ComingSoon', ['title' => 'Pesanan'])
        ->middleware('can:viewAny,'.Order::class)->name('orders.index');

    Route::inertia('/audit-log', 'ComingSoon', ['title' => 'Audit Log'])
        ->middleware('can:viewAny,'.StockMovement::class)->name('audit.index');

    Route::inertia('/users', 'ComingSoon', ['title' => 'Pengguna'])
        ->middleware('can:viewAny,'.User::class)->name('users.index');
    Route::inertia('/users/create', 'ComingSoon', ['title' => 'Tambah pengguna'])
        ->middleware('can:create,'.User::class)->name('users.create');

    Route::inertia('/reports', 'ComingSoon', ['title' => 'Laporan'])
        ->middleware('can:view-reports')->name('reports.index');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
