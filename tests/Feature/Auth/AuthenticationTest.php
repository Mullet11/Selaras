<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

test('halaman login bisa dibuka', function () {
    $this->get('/login')->assertOk();
});

test('pengguna bisa login dan waktu login terakhir dicatat', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

test('kata sandi salah ditolak dengan pesan generik', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'salah-sandi'])
        ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

    $this->assertGuest();
});

test('email yang tidak terdaftar mendapat pesan yang sama (tidak membocorkan akun)', function () {
    $this->post('/login', ['email' => 'tidak-ada@selaras.test', 'password' => 'apa-saja'])
        ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

    $this->assertGuest();
});

test('login dibatasi setelah 5 kali gagal', function () {
    $user = User::factory()->create();
    RateLimiter::clear(strtolower($user->email).'|127.0.0.1');

    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', ['email' => $user->email, 'password' => 'salah-sandi']);
    }

    // Percobaan ke-6, walau kata sandi benar, tetap ditolak
    $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $response->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Terlalu banyak percobaan masuk');
    $this->assertGuest();
});

test('pengguna nonaktif tidak bisa login, pesannya tetap generik', function () {
    $user = User::factory()->create();
    $user->forceFill(['is_active' => false])->save();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

    $this->assertGuest();
});

test('sesi pengguna yang dinonaktifkan diputus pada request berikutnya', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/')->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->get('/')->assertRedirect('/login');
    $this->assertGuest();
});

test('pengguna bisa logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/login');
});

test('halaman registrasi publik tidak ada', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'X', 'email' => 'x@x.test', 'password' => 'password'])->assertNotFound();
});
