<?php

use App\Enums\Role;
use App\Models\User;

/*
| Matriks hak akses tech.md §7: setiap halaman × setiap peran.
| 200 = boleh dibuka, 403 = ditolak server (bukan hanya disembunyikan di menu).
*/
dataset('akses_halaman', [
    //                       URL                 owner admin_gudang staf
    'dasbor' => ['/', 200, 200, 200],
    'produk' => ['/products', 200, 200, 200],
    'tambah produk' => ['/products/create', 200, 200, 403],
    'stok pusat' => ['/stock', 200, 200, 200],
    'integrasi shopify' => ['/integrations/shopify', 200, 200, 200],
    'pesanan' => ['/orders', 200, 200, 200],
    'audit log' => ['/audit-log', 200, 403, 403],
    'pengguna' => ['/users', 200, 403, 403],
    'tambah pengguna' => ['/users/create', 200, 403, 403],
    'laporan' => ['/reports', 200, 200, 403],
]);

test('akses halaman sesuai peran', function (string $url, int $owner, int $adminGudang, int $staf) {
    $expected = [
        Role::Owner->value => $owner,
        Role::AdminGudang->value => $adminGudang,
        Role::Staf->value => $staf,
    ];

    foreach ($expected as $role => $status) {
        $user = User::factory()->role(Role::from($role))->create();

        $this->actingAs($user)->get($url)->assertStatus($status);
    }
})->with('akses_halaman');

test('tamu diarahkan ke login untuk semua halaman', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with([
    '/', '/products', '/products/create', '/stock', '/integrations/shopify',
    '/orders', '/audit-log', '/users', '/users/create', '/reports',
]);

test('halaman 403 berbahasa Indonesia dan mengarahkan kembali ke Dasbor (regresi D-05)', function () {
    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('audit.index'))
        ->assertForbidden()
        ->assertSee('Tidak berwenang')
        ->assertSee('Kembali ke Dasbor')
        ->assertDontSee('THIS ACTION IS UNAUTHORIZED', false);
});

test('halaman dan aksi simulasi lama sudah tidak ada', function (string $method, string $url) {
    $this->actingAs(User::factory()->role(Role::Owner)->create())->{$method}($url)->assertNotFound();
})->with([
    ['get', '/simulation'], ['post', '/simulation/orders'], ['post', '/simulation/oversell-test'], ['get', '/marketplaces'],
    ['post', '/orders/1/cancel'], ['post', '/orders/1/return'],
]);
