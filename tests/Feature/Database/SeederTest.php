<?php

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Models\Marketplace;
use App\Models\MarketplaceListing;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;

beforeEach(function () {
    // Kata sandi dummy khusus uji, agar test tidak bergantung pada isi .env
    config(['app.seed_default_password' => 'kata-sandi-uji-123']);
    $this->seed();
});

test('seeder membuat 3 akun demo, satu per peran', function () {
    expect(User::count())->toBe(3);

    foreach (Role::cases() as $role) {
        expect(User::where('role', $role)->where('is_active', true)->count())->toBe(1);
    }
});

test('seeder membuat 3 toko marketplace simulasi', function () {
    expect(Marketplace::orderBy('id')->pluck('name')->all())
        ->toBe(['Shopee (simulasi)', 'Tokopedia (simulasi)', 'TikTok Shop (simulasi)']);
});

test('setiap produk punya stok, 3 listing tersinkron, dan 1 movement initial', function () {
    $count = Product::count();

    expect($count)->toBe(50)
        ->and(Stock::count())->toBe($count)
        ->and(MarketplaceListing::count())->toBe($count * 3)
        ->and(StockMovement::where('source', MovementSource::Initial)->count())->toBe($count);

    // Stok di setiap listing sama dengan stok pusat
    $notSynced = MarketplaceListing::join('stock', 'stock.product_id', '=', 'marketplace_listings.product_id')
        ->whereColumn('marketplace_listings.synced_qty', '!=', 'stock.quantity')
        ->count();

    expect($notSynced)->toBe(0);
});

test('seeder gagal bila SEED_DEFAULT_PASSWORD kosong', function () {
    config(['app.seed_default_password' => null]);

    expect(fn () => $this->seed(\Database\Seeders\UserSeeder::class))
        ->toThrow(RuntimeException::class, 'SEED_DEFAULT_PASSWORD');
});
