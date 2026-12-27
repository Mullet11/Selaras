<?php

use App\Enums\Role;
use App\Models\User;

test('kartu dasbor menghitung produk, stok menipis, stok habis, dan pesanan hari ini', function () {
    produkDenganStok(50, ['min_stock' => 5]);
    $menipis = produkDenganStok(4, ['min_stock' => 5]);
    produkDenganStok(0, ['min_stock' => 5]);

    hubungkanKeShopify($menipis);
    pesananShopify('#1001', [[$menipis, 1]]);

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->get('/')
        ->assertInertia(fn ($page) => $page->component('Dashboard')
            ->where('stats.products', 3)
            ->where('stats.low', 1)
            ->where('stats.empty', 1)
            ->where('stats.ordersToday', 1)
            ->has('chart.days', 7)
            ->has('chart.series', 1)
            ->where('chart.series.0.data.6', 1 * $menipis->price)
            ->where('lowStock.total', 2)
            ->where('lowStock.items.0.quantity', 0));
});

test('owner dan admin gudang melihat aktivitas stok, staf melihat pesanan terbaru', function () {
    produkDenganStok(10);

    foreach ([Role::Owner, Role::AdminGudang] as $role) {
        $this->actingAs(User::factory()->role($role)->create())->get('/')
            ->assertInertia(fn ($page) => $page->has('activity', 1)->where('recentOrders', null));
    }

    $this->actingAs(User::factory()->role(Role::Staf)->create())->get('/')
        ->assertInertia(fn ($page) => $page->where('activity', null)->has('recentOrders', 0));
});
