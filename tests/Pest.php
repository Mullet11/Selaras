<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Uji konkurensi: proses anak butuh data yang sudah di-commit, jadi tabel dikosongkan, bukan di-rollback
pest()->extend(TestCase::class)
    ->use(\Illuminate\Foundation\Testing\DatabaseTruncation::class)
    ->in('Concurrency');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Tiga toko simulasi (Shopee, Tokopedia, TikTok Shop). */
function tokoSimulasi(): \Illuminate\Support\Collection
{
    (new \Database\Seeders\MarketplaceSeeder)->run();

    return \App\Models\Marketplace::orderBy('id')->get();
}

/**
 * Produk dengan stok awal lewat StockService, tayang di toko yang diberikan (default: semua).
 *
 * @param  list<int>|null  $listedIds
 */
function produkDenganStok(int $qty, ?array $listedIds = null, array $attributes = []): \App\Models\Product
{
    $toko = tokoSimulasi();
    $user = \App\Models\User::factory()->role(\App\Enums\Role::Owner)->create();
    $product = \App\Models\Product::factory()->create($attributes);

    \Illuminate\Support\Facades\DB::transaction(function () use ($product, $qty, $listedIds, $toko, $user) {
        app(\App\Services\MarketplaceSyncService::class)->setListings($product, $listedIds ?? $toko->pluck('id')->all(), 0);
        app(\App\Services\StockService::class)->createInitial($product, $qty, $user);
    });

    return $product->fresh(['stock', 'listings']);
}
