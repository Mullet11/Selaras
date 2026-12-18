<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

test('audit log hanya untuk Owner', function () {
    produkDenganStok(5);

    $this->actingAs(User::factory()->role(Role::AdminGudang)->create())->get(route('audit.index'))->assertForbidden();
    $this->actingAs(User::factory()->role(Role::Staf)->create())->get(route('audit.index'))->assertForbidden();

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->get(route('audit.index'))
        ->assertInertia(fn ($page) => $page->component('AuditLog/Index')
            ->has('movements.data', 1)
            ->where('movements.data.0.source', 'initial')
            ->where('movements.data.0.delta', 5));
});

test('tidak ada route untuk mengubah atau menghapus audit log', function () {
    $mutating = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'audit-log'))
        ->flatMap(fn ($r) => $r->methods())
        ->reject(fn ($m) => in_array($m, ['GET', 'HEAD']));

    expect($mutating->all())->toBe([]);

    $owner = User::factory()->role(Role::Owner)->create();
    foreach (['post', 'put', 'patch', 'delete'] as $method) {
        $this->actingAs($owner)->{$method}('/audit-log/1')->assertNotFound();
    }
});

test('audit log bisa difilter produk dan sumber, dan menampilkan alasan penyesuaian', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $a = produkDenganStok(10);
    produkDenganStok(7);

    $this->actingAs($owner)->post(route('stock.adjust', $a), ['quantity' => 8, 'reason' => 'Hilang', 'note' => 'cek rak']);

    $this->actingAs($owner)->get(route('audit.index', ['product' => $a->id]))
        ->assertInertia(fn ($page) => $page->has('movements.data', 2));

    $this->actingAs($owner)->get(route('audit.index', ['source' => 'adjustment']))
        ->assertInertia(fn ($page) => $page->has('movements.data', 1)
            ->where('movements.data.0.delta', -2)
            ->where('movements.data.0.reason', 'Hilang'));
});
