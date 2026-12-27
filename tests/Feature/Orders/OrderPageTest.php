<?php

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\User;

beforeEach(function () {
    $this->a = produkDenganStok(20);
    $this->b = produkDenganStok(10);
    hubungkanKeShopify($this->a);
    hubungkanKeShopify($this->b);
});

test('detail pesanan menampilkan barang, status Shopify, dan pergerakan stok', function () {
    $order = pesananShopify('#1001', [[$this->a, 3], [$this->b, 2]]);

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('orders.show', $order))
        ->assertInertia(fn ($page) => $page->component('Orders/Show')
            ->where('order.code', '#1001')
            ->where('order.status_label', 'Aktif')
            ->where('order.external_status', 'Dibayar, belum dikirim')
            ->has('order.items', 2)
            ->has('movements', 2)
            ->missing('can'));
});

test('daftar pesanan bisa difilter status dan tanggal', function () {
    pesananShopify('#1001', [[$this->a, 3], [$this->b, 2]]);
    pesananShopify('#1002', [[$this->a, 1]]);
    pesananShopify('#1002', [[$this->a, 1]], cancelled: true);
    $user = User::factory()->role(Role::Staf)->create();

    $this->actingAs($user)->get(route('orders.index', ['status' => 'completed']))
        ->assertInertia(fn ($page) => $page->has('orders.data', 1)->where('orders.data.0.item_qty', 5));
    $this->actingAs($user)->get(route('orders.index', ['status' => 'cancelled']))
        ->assertInertia(fn ($page) => $page->has('orders.data', 1)->where('orders.data.0.code', '#1002'));
    $this->actingAs($user)->get(route('orders.index', ['from' => now()->toDateString(), 'to' => now()->toDateString()]))
        ->assertInertia(fn ($page) => $page->has('orders.data', 2));
    $this->actingAs($user)->get(route('orders.index', ['status' => 'returned']))->assertSessionHasErrors('status');
});

test('pesanan multi-barang tidak memotong stok sama sekali bila satu barang kurang', function () {
    pesananShopify('#1001', [[$this->a, 5], [$this->b, 11]]);

    expect(Order::sole()->status)->toBe(OrderStatus::NeedsReview)
        ->and($this->a->stock->fresh()->quantity)->toBe(20)
        ->and($this->b->stock->fresh()->quantity)->toBe(10);
});
