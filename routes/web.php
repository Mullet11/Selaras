<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderSimulationController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
| Semua halaman aplikasi butuh login dan akun aktif (tech.md §10).
| Izin dicek di server: middleware `can:` atau $this->authorize() / Form Request di controller.
*/
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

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

    Route::post('/simulation/oversell-test', [OrderSimulationController::class, 'oversellTest'])
        ->middleware('throttle:5,1')->name('simulation.oversell');

    // Pesanan
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/return', [OrderController::class, 'return'])->name('orders.return');

    // Audit log: hanya baca, tidak ada route ubah/hapus
    Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');

    // Pengguna (Owner)
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::patch('/users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');

    // Laporan + ekspor CSV
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])
        ->middleware('throttle:10,1')->name('reports.export');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
