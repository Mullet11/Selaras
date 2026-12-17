<?php

use App\Models\User;

test('tamu diarahkan ke halaman login', function () {
    $this->get('/')->assertRedirect('/login');
});

test('pengguna yang login bisa membuka dasbor', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk();
});
