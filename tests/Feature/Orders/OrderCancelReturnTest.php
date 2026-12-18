<?php

use App\Enums\MovementSource;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Exceptions\OrderRejectedException;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Support\Str;

/** Pesanan berisi 2 produk: A (stok 20, pesan 3) dan B (stok 10, pesan 2). */
function pesananContoh(): array
{
    $a = produkDenganStok(20);
    $b = produkDenganStok(10);
    $order = app(OrderService::class)->place(
        tokoSimulasi()->first(),
        [['product_id' => $a->id, 'qty' => 3], ['product_id' => $b->id, 'qty' => 2]],
        User::factory()->role(Role::Staf)->create(),
        (string) Str::uuid(),
    );

    return [$order, $a, $b];
}

test('batal pesanan mengembalikan stok, mencatat movement cancel, dan menyinkronkan 3 toko', function () {
    [$order, $a, $b] = pesananContoh();
    $admin = User::factory()->role(Role::AdminGudang)->create();

    $this->actingAs($admin)
        ->post(route('orders.cancel', $order))
        ->assertRedirect()
        ->assertSessionHas('success');

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Cancelled)
        ->and($order->cancelled_at)->not->toBeNull()
        ->and($a->stock->fresh()->quantity)->toBe(20)
        ->and($b->stock->fresh()->quantity)->toBe(10)
        ->and($a->listings()->pluck('synced_qty')->unique()->all())->toBe([20])
        ->and($b->listings()->pluck('synced_qty')->unique()->all())->toBe([10]);

    $movements = StockMovement::where('order_id', $order->id)->where('source', MovementSource::Cancel)->get();
    expect($movements)->toHaveCount(2)
        ->and($movements->every(fn ($m) => $m->user_id === $admin->id && $m->delta > 0))->toBeTrue();
});

test('retur mengembalikan stok dan mencatat movement return', function () {
    [$order, $a] = pesananContoh();

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->post(route('orders.return', $order))
        ->assertSessionHas('success');

    expect($order->fresh()->status)->toBe(OrderStatus::Returned)
        ->and($a->stock->fresh()->quantity)->toBe(20)
        ->and(StockMovement::where('order_id', $order->id)->where('source', MovementSource::Return)->count())->toBe(2);
});

test('pesanan yang sudah dibatalkan tidak bisa dibatalkan atau diretur lagi', function () {
    [$order, $a] = pesananContoh();
    $owner = User::factory()->role(Role::Owner)->create();

    $this->actingAs($owner)->post(route('orders.cancel', $order))->assertSessionHas('success');
    $this->actingAs($owner)->post(route('orders.cancel', $order))->assertSessionHas('error', "Pesanan {$order->code} sudah Dibatalkan. Tidak bisa diproses lagi.");
    $this->actingAs($owner)->post(route('orders.return', $order))->assertSessionHas('error');

    // Stok hanya kembali sekali
    expect($a->stock->fresh()->quantity)->toBe(20)
        ->and(StockMovement::where('order_id', $order->id)->whereIn('source', [MovementSource::Cancel, MovementSource::Return])->count())->toBe(2);

    expect(fn () => app(OrderService::class)->cancel($order, $owner))->toThrow(OrderRejectedException::class);
});

test('staf tidak bisa membatalkan atau meretur pesanan', function () {
    [$order, $a] = pesananContoh();
    $staf = User::factory()->role(Role::Staf)->create();

    $this->actingAs($staf)->post(route('orders.cancel', $order))->assertForbidden();
    $this->actingAs($staf)->post(route('orders.return', $order))->assertForbidden();

    expect($order->fresh()->status)->toBe(OrderStatus::Completed)
        ->and($a->stock->fresh()->quantity)->toBe(17);
});

test('detail pesanan: tombol batal/retur hanya untuk peran yang boleh dan pesanan yang masih Selesai', function () {
    [$order] = pesananContoh();

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('orders.show', $order))
        ->assertInertia(fn ($page) => $page->component('Orders/Show')
            ->where('can.cancel', false)->where('can.return', false)
            ->has('order.items', 2)
            ->has('movements', 2));

    $admin = User::factory()->role(Role::AdminGudang)->create();
    $this->actingAs($admin)
        ->get(route('orders.show', $order))
        ->assertInertia(fn ($page) => $page->where('can.cancel', true)->where('order.items.0.current_qty', 17));

    $this->actingAs($admin)->post(route('orders.cancel', $order));
    $this->actingAs($admin)
        ->get(route('orders.show', $order))
        ->assertInertia(fn ($page) => $page->where('can.cancel', false)->where('can.return', false)->has('movements', 4));
});

test('daftar pesanan bisa difilter toko dan status', function () {
    [$order] = pesananContoh();
    $user = User::factory()->role(Role::Staf)->create();

    $this->actingAs($user)->get(route('orders.index'))
        ->assertInertia(fn ($page) => $page->component('Orders/Index')->has('orders.data', 1)->where('orders.data.0.item_qty', 5));

    $this->actingAs($user)->get(route('orders.index', ['status' => 'cancelled']))
        ->assertInertia(fn ($page) => $page->has('orders.data', 0));

    $other = tokoSimulasi()->last();
    $this->actingAs($user)->get(route('orders.index', ['marketplace' => $other->id]))
        ->assertInertia(fn ($page) => $page->has('orders.data', 0));

    $this->actingAs($user)->get(route('orders.index', ['from' => now()->toDateString(), 'to' => now()->toDateString()]))
        ->assertInertia(fn ($page) => $page->has('orders.data', 1));
});
