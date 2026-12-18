<?php

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\OversellTestRunner;

/*
| Uji konkurensi sungguhan (tech.md §11.3).
| Proses anak (php artisan selaras:place-one) memakai koneksi database sendiri, jadi data uji harus
| benar-benar di-commit. Karena itu suite ini memakai DatabaseTruncation, bukan RefreshDatabase
| (lihat tests/Pest.php). Proses anak mewarisi variabel lingkungan dari phpunit.xml (DB selaras_test).
*/

test('dari 5 pesanan paralel untuk stok 1, tepat 1 diterima dan stok akhir 0', function () {
    tokoSimulasi();
    $owner = User::factory()->role(Role::Owner)->create();
    $product = produkDenganStok(1);

    $result = app(OversellTestRunner::class)->run(5, $owner, $product, restore: false);

    expect($result['errors'])->toBe(0, implode("\n", $result['lines']))
        ->and($result['accepted'])->toBe(1)
        ->and($result['rejected'])->toBe(4)
        ->and($result['final_qty'])->toBe(0)
        ->and($result['passed'])->toBeTrue()
        ->and($product->stock->fresh()->quantity)->toBe(0)
        ->and(Order::count())->toBe(1)
        ->and(StockMovement::where('source', MovementSource::Order)->count())->toBe(1)
        ->and($product->listings()->pluck('synced_qty')->unique()->all())->toBe([0]);
});

test('stok produk dikembalikan lewat penyesuaian setelah pengujian', function () {
    tokoSimulasi();
    $owner = User::factory()->role(Role::Owner)->create();

    $result = app(OversellTestRunner::class)->run(3, $owner);

    $demo = \App\Models\Product::where('sku', OversellTestRunner::DEMO_SKU)->sole();
    expect($result['passed'])->toBeTrue(implode("\n", $result['lines']))
        ->and($result['restored_to'])->toBe(10)
        ->and($demo->stock->fresh()->quantity)->toBe(10)
        ->and(StockMovement::where('product_id', $demo->id)->where('source', MovementSource::Adjustment)->pluck('reason')->unique()->all())->toBe(['Lainnya']);
});
