<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\OversellTestRunner;

test('tombol uji oversell hanya untuk Owner', function (Role $role) {
    $this->mock(OversellTestRunner::class)->shouldNotReceive('run');

    $this->actingAs(User::factory()->role($role)->create())
        ->post(route('simulation.oversell'), ['n' => 2])
        ->assertForbidden();
})->with([Role::AdminGudang, Role::Staf]);

test('owner menjalankan uji oversell dan hasilnya tampil di halaman simulasi', function () {
    $owner = User::factory()->role(Role::Owner)->create();

    $this->mock(OversellTestRunner::class)
        ->shouldReceive('run')->once()->withArgs(fn ($n, $user) => $n === 5 && $user->is($owner))
        ->andReturn([
            'n' => 5, 'product' => ['id' => 1, 'sku' => 'DEMO-OVERSELL', 'name' => 'Produk Uji Oversell (demo)'],
            'marketplace' => 'Shopee (simulasi)', 'qty_before_test' => 10, 'accepted' => 1, 'rejected' => 4, 'errors' => 0,
            'final_qty' => 0, 'orders_created' => 1, 'restored_to' => 10, 'passed' => true, 'duration_ms' => 3000, 'lines' => [],
        ]);

    $this->actingAs($owner)
        ->post(route('simulation.oversell'), ['n' => 5])
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->actingAs($owner)->get(route('simulation.index'))
        ->assertInertia(fn ($page) => $page->where('oversellResult.accepted', 1)->where('oversellResult.passed', true));
});

test('jumlah pesanan bersamaan dibatasi 2, 5, atau 10', function () {
    $this->mock(OversellTestRunner::class)->shouldNotReceive('run');

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->post(route('simulation.oversell'), ['n' => 500])
        ->assertSessionHasErrors('n');
});
