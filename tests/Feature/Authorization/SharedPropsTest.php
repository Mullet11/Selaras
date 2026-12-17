<?php

use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// Props Inertia tidak boleh membawa data sensitif (tech.md §8 S14)

test('props bersama hanya berisi id, nama, dan peran pengguna', function () {
    $user = User::factory()->role(Role::Staf)->create();
    User::factory()->create(['email' => 'orang-lain@selaras.test']);

    $response = $this->actingAs($user)->get('/');

    $response->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.id', $user->id)
        ->where('auth.user.name', $user->name)
        ->where('auth.user.role', 'staf')
        ->missing('auth.user.email')
        ->missing('auth.user.password')
        ->missing('auth.user.remember_token')
        ->etc()
    );

    // Pengecekan menyeluruh pada isi respons mentah
    $html = $response->getContent();
    expect($html)
        ->not->toContain($user->email)
        ->not->toContain('orang-lain@selaras.test')
        ->not->toContain('remember_token')
        ->not->toContain('$2y$'); // awalan hash bcrypt
});

test('flag izin di props mengikuti peran', function (Role $role, array $flags) {
    $user = User::factory()->role($role)->create();

    $this->actingAs($user)->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('auth.can', $flags)->etc());
})->with([
    'owner' => [Role::Owner, [
        'manageProducts' => true, 'manageStock' => true, 'cancelOrders' => true,
        'viewAudit' => true, 'manageUsers' => true, 'viewReports' => true, 'oversellTest' => true,
    ]],
    'admin gudang' => [Role::AdminGudang, [
        'manageProducts' => true, 'manageStock' => true, 'cancelOrders' => true,
        'viewAudit' => false, 'manageUsers' => false, 'viewReports' => true, 'oversellTest' => false,
    ]],
    'staf' => [Role::Staf, [
        'manageProducts' => false, 'manageStock' => false, 'cancelOrders' => false,
        'viewAudit' => false, 'manageUsers' => false, 'viewReports' => false, 'oversellTest' => false,
    ]],
]);
