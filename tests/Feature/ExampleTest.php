<?php

test('tamu yang membuka halaman utama diarahkan ke login', function () {
    $this->get('/')->assertRedirect('/login');
});

test('setiap respons memuat header keamanan', function () {
    $this->get('/login')
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin');
});
