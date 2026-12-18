<?php

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\OrderRejectedException;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Support\Str;

test('pesanan mengurangi stok, mencatat movement, dan menyinkronkan 3 toko', function () {
    $staf = User::factory()->role(Role::Staf)->create();
    $product = produkDenganStok(42, attributes: ['price' => 38000]);
    $shopee = tokoSimulasi()->firstWhere('code', 'shopee');

    $this->actingAs($staf)
        ->post(route('simulation.store'), [
            'marketplace_id' => $shopee->id,
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $order = Order::sole();
    expect($order->code)->toMatch('/^SIM-\d{4,}$/')
        ->and($order->marketplace_id)->toBe($shopee->id)
        ->and($order->total)->toBe(76000)
        ->and($order->items)->toHaveCount(1);

    $product->refresh();
    expect($product->stock->quantity)->toBe(40)
        ->and($product->listings->every(fn ($l) => $l->synced_qty === 40))->toBeTrue();

    $movement = StockMovement::where('order_id', $order->id)->sole();
    expect($movement->source)->toBe(MovementSource::Order)
        ->and($movement->qty_before)->toBe(42)
        ->and($movement->qty_after)->toBe(40)
        ->and($movement->user_id)->toBe($staf->id);

    // Hasil terakhir tersimpan di sesi dengan pesan "a → b"
    $this->actingAs($staf)->get(route('simulation.index'))
        ->assertInertia(fn ($page) => $page->component('Simulation/Index')
            ->where('results.0.ok', true)
            ->where('results.0.message', fn ($m) => str_contains($m, '42 → 40')));
});

test('stok tidak cukup → pesanan ditolak dengan pesan jelas dan tidak ada yang berubah', function () {
    $user = User::factory()->role(Role::Owner)->create();
    $product = produkDenganStok(1, attributes: ['name' => 'Pashmina Ceruty Babydoll']);
    $toko = tokoSimulasi()->first();

    $this->actingAs($user)
        ->post(route('simulation.store'), [
            'marketplace_id' => $toko->id,
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertRedirect()
        ->assertSessionHas('error', 'Pesanan ditolak. Stok Pashmina Ceruty Babydoll tinggal 1, diminta 2.');

    expect(Order::count())->toBe(0)
        ->and($product->stock->fresh()->quantity)->toBe(1)
        ->and($product->listings()->pluck('synced_qty')->unique()->all())->toBe([1])
        ->and(StockMovement::where('source', MovementSource::Order)->count())->toBe(0);
});

test('kunci idempotensi yang sama hanya menghasilkan satu pesanan', function () {
    $user = User::factory()->role(Role::Staf)->create();
    $product = produkDenganStok(10);
    $payload = [
        'marketplace_id' => tokoSimulasi()->first()->id,
        'items' => [['product_id' => $product->id, 'qty' => 3]],
        'idempotency_key' => (string) Str::uuid(),
    ];

    $this->actingAs($user)->post(route('simulation.store'), $payload)->assertSessionHas('success');
    $this->actingAs($user)->post(route('simulation.store'), $payload)->assertSessionHas('success');

    expect(Order::count())->toBe(1)
        ->and($product->stock->fresh()->quantity)->toBe(7)
        ->and(StockMovement::where('source', MovementSource::Order)->count())->toBe(1);
});

test('pesanan multi-barang dibatalkan seluruhnya bila satu barang kurang', function () {
    $user = User::factory()->role(Role::Owner)->create();
    $cukup = produkDenganStok(10);
    $kurang = produkDenganStok(1);

    expect(fn () => app(OrderService::class)->place(
        tokoSimulasi()->first(),
        [['product_id' => $cukup->id, 'qty' => 5], ['product_id' => $kurang->id, 'qty' => 2]],
        $user,
        (string) Str::uuid(),
    ))->toThrow(InsufficientStockException::class);

    expect(Order::count())->toBe(0)
        ->and($cukup->stock->fresh()->quantity)->toBe(10)
        ->and($kurang->stock->fresh()->quantity)->toBe(1)
        ->and($cukup->listings()->pluck('synced_qty')->unique()->all())->toBe([10]);
});

test('baris dengan produk yang sama digabung sebelum stok diperiksa', function () {
    $user = User::factory()->role(Role::Owner)->create();
    $product = produkDenganStok(3);

    expect(fn () => app(OrderService::class)->place(
        tokoSimulasi()->first(),
        [['product_id' => $product->id, 'qty' => 2], ['product_id' => $product->id, 'qty' => 2]],
        $user,
        (string) Str::uuid(),
    ))->toThrow(InsufficientStockException::class, 'tinggal 3, diminta 4');

    expect($product->stock->fresh()->quantity)->toBe(3);
});

test('produk yang tidak tayang di toko itu ditolak', function () {
    $toko = tokoSimulasi();
    $user = User::factory()->role(Role::Owner)->create();
    $product = produkDenganStok(10, [$toko[0]->id]); // hanya tayang di toko pertama

    expect(fn () => app(OrderService::class)->place($toko[1], [['product_id' => $product->id, 'qty' => 1]], $user, (string) Str::uuid()))
        ->toThrow(OrderRejectedException::class, 'tidak tayang');

    expect($product->stock->fresh()->quantity)->toBe(10);
});

test('validasi form pesanan', function (array $override, string $field) {
    $product = produkDenganStok(10);
    $payload = array_merge([
        'marketplace_id' => tokoSimulasi()->first()->id,
        'items' => [['product_id' => $product->id, 'qty' => 1]],
        'idempotency_key' => (string) Str::uuid(),
    ], $override);

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->post(route('simulation.store'), $payload)
        ->assertSessionHasErrors($field);

    expect(Order::count())->toBe(0);
})->with([
    'tanpa toko' => [['marketplace_id' => null], 'marketplace_id'],
    'tanpa barang' => [['items' => []], 'items'],
    'jumlah nol' => [['items' => [['product_id' => 1, 'qty' => 0]]], 'items.0.qty'],
    'produk tidak ada' => [['items' => [['product_id' => 999999, 'qty' => 1]]], 'items.0.product_id'],
    'kunci bukan UUID' => [['idempotency_key' => 'abc'], 'idempotency_key'],
]);
