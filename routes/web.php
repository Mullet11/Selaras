<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Integrations\ShopifyController;
use App\Http\Controllers\OrderController;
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

    // Integrasi Shopify. Halaman dipolling tiap 5 detik; aksi yang memanggil API Shopify dibatasi lebih ketat.
    Route::get('/integrations/shopify', [ShopifyController::class, 'index'])
        ->middleware('throttle:60,1')->name('shopify.index');
    Route::middleware('throttle:20,1')->prefix('/integrations/shopify')->name('shopify.')->group(function () {
        Route::post('/connect', [ShopifyController::class, 'connect'])->name('connect');
        Route::post('/run', [ShopifyController::class, 'run'])->name('run');
        Route::post('/listings', [ShopifyController::class, 'link'])->name('link');
        Route::post('/export', [ShopifyController::class, 'export'])->name('export');
        Route::delete('/listings/{listing}', [ShopifyController::class, 'unlink'])->name('unlink');
        Route::post('/listings/{listing}/resolve', [ShopifyController::class, 'resolve'])->name('resolve');
    });

    // Pesanan dari Shopify (hanya baca)
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');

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
