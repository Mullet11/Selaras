<?php

use App\Enums\Role;
use App\Models\User;

test('owner bisa menambah pengguna dengan peran yang dipilih', function () {
    $owner = User::factory()->role(Role::Owner)->create();

    $this->actingAs($owner)
        ->post(route('users.store'), [
            'name' => 'Pegawai Baru',
            'email' => 'Pegawai.Baru@Selaras.test',
            'role' => 'admin_gudang',
            'password' => 'rahasia-uji-123',
            'password_confirmation' => 'rahasia-uji-123',
        ])
        ->assertRedirect(route('users.index'));

    $user = User::where('email', 'pegawai.baru@selaras.test')->sole();
    expect($user->role)->toBe(Role::AdminGudang)->and($user->is_active)->toBeTrue();
});

test('validasi tambah pengguna', function (array $override, string $field) {
    User::factory()->create(['email' => 'ada@selaras.test']);

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->post(route('users.store'), array_merge([
            'name' => 'Pegawai',
            'email' => 'baru@selaras.test',
            'role' => 'staf',
            'password' => 'rahasia-uji-123',
            'password_confirmation' => 'rahasia-uji-123',
        ], $override))
        ->assertSessionHasErrors($field);
})->with([
    'email sudah dipakai' => [['email' => 'ADA@selaras.test'], 'email'],
    'email tidak valid' => [['email' => 'bukan-email'], 'email'],
    'peran tidak dikenal' => [['role' => 'superadmin'], 'role'],
    'kata sandi pendek' => [['password' => 'pendek', 'password_confirmation' => 'pendek'], 'password'],
    'konfirmasi beda' => [['password_confirmation' => 'lain-lagi-123'], 'password'],
]);

test('owner bisa mengubah nama dan peran pengguna lain', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $staf = User::factory()->role(Role::Staf)->create();

    $this->actingAs($owner)
        ->put(route('users.update', $staf), ['name' => 'Nama Baru', 'role' => 'admin_gudang'])
        ->assertRedirect(route('users.index'));

    expect($staf->fresh()->role)->toBe(Role::AdminGudang)->and($staf->fresh()->name)->toBe('Nama Baru');
});

test('owner tidak bisa menurunkan peran atau menonaktifkan dirinya sendiri', function () {
    $owner = User::factory()->role(Role::Owner)->create();

    $this->actingAs($owner)
        ->put(route('users.update', $owner), ['name' => 'Owner', 'role' => 'staf'])
        ->assertSessionHasErrors('role');

    $this->actingAs($owner)
        ->patch(route('users.deactivate', $owner))
        ->assertSessionHas('error');

    $owner->refresh();
    expect($owner->role)->toBe(Role::Owner)->and($owner->is_active)->toBeTrue();
});

test('pengguna yang dinonaktifkan tidak bisa login dan sesinya diputus', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $staf = User::factory()->role(Role::Staf)->create(['password' => 'rahasia-uji-123']);

    $this->actingAs($owner)->patch(route('users.deactivate', $staf))->assertSessionHas('success');
    expect($staf->fresh()->is_active)->toBeFalse();

    // Sesi yang sedang berjalan diputus oleh middleware `active`
    $this->actingAs($staf->fresh())->get('/')->assertRedirect(route('login'));
    $this->assertGuest();

    // Login baru ditolak
    $this->post('/login', ['email' => $staf->email, 'password' => 'rahasia-uji-123']);
    $this->assertGuest();

    // Diaktifkan lagi → bisa login
    $this->actingAs($owner)->patch(route('users.activate', $staf))->assertSessionHas('success');
    auth()->logout();
    $this->post('/login', ['email' => $staf->email, 'password' => 'rahasia-uji-123']);
    $this->assertAuthenticatedAs($staf->fresh());
});

test('selain owner tidak bisa mengelola pengguna', function (Role $role) {
    $actor = User::factory()->role($role)->create();
    $target = User::factory()->role(Role::Staf)->create();

    $this->actingAs($actor)->get(route('users.index'))->assertForbidden();
    $this->actingAs($actor)->get(route('users.edit', $target))->assertForbidden();
    $this->actingAs($actor)->post(route('users.store'), ['name' => 'x', 'email' => 'x@x.test', 'role' => 'owner', 'password' => 'rahasia-uji-123', 'password_confirmation' => 'rahasia-uji-123'])->assertForbidden();
    $this->actingAs($actor)->put(route('users.update', $target), ['name' => 'x', 'role' => 'owner'])->assertForbidden();
    $this->actingAs($actor)->patch(route('users.deactivate', $target))->assertForbidden();
    // Tidak bisa menaikkan peran sendiri
    $this->actingAs($actor)->put(route('users.update', $actor), ['name' => 'x', 'role' => 'owner'])->assertForbidden();

    expect($actor->fresh()->role)->toBe($role)->and($target->fresh()->is_active)->toBeTrue();
})->with([Role::AdminGudang, Role::Staf]);

test('email pengguna hanya dikirim di halaman pengguna milik Owner', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $other = User::factory()->role(Role::Staf)->create(['email' => 'rahasia@selaras.test']);

    $this->actingAs($owner)->get(route('users.index'))
        ->assertInertia(fn ($page) => $page->component('Users/Index')->has('users', 2));

    $this->actingAs($owner)->get('/')->assertDontSee('rahasia@selaras.test', false);
    $this->actingAs($owner)->get(route('orders.index'))->assertDontSee('rahasia@selaras.test', false);
});
