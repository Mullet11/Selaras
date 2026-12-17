<?php

use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\OrderSimulationController;
use App\Http\Controllers\ProductController;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use App\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

/*
| Semua halaman aplikasi butuh login dan akun aktif (tech.md §10).
| Izin dicek di server: middleware `can:` atau $this->authorize() / Form Request di controller.
*/
Route::middleware(['auth', 'active'])->group(function () {
    Route::inertia('/', 'Dashboard')->name('dashboard');

    // Produk
    Route::resource('products', ProductController::class)->except(['show']);

    // Stok Pusat
    Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
    Route::post('/stock/{product}/restock', [StockController::class, 'restock'])->name('stock.restock');
    Route::post('/stock/{product}/adjust', [StockController::class, 'adjust'])->name('stock.adjust');

    // Marketplace (dipolling tiap 5 detik, jadi dibatasi 60 request/menit)
    Route::get('/marketplaces', [MarketplaceController::class, 'index'])
        ->middleware('throttle:60,1')->name('marketplaces.index');

    // Simulasi pesanan
    Route::get('/simulation', [OrderSimulationController::class, 'index'])->name('simulation.index');
    Route::post('/simulation/orders', [OrderSimulationController::class, 'store'])->name('simulation.store');

    // Modul berikut dibangun di Fase 5 tahap berikutnya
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
