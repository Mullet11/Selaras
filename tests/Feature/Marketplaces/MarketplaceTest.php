<?php

use App\Enums\Role;
use App\Models\User;

test('halaman marketplace menampilkan ringkasan 3 toko dan listing yang tayang', function () {
    $toko = tokoSimulasi();
    produkDenganStok(12);
    produkDenganStok(5, [$toko[0]->id]); // hanya tayang di toko pertama

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('marketplaces.index'))
        ->assertInertia(fn ($page) => $page->component('Marketplaces/Index')
            ->has('marketplaces', 3)
            ->where('marketplaces.0.listed_count', 2)
            ->where('marketplaces.1.listed_count', 1)
            ->where('marketplaces.0.out_of_sync', 0)
            ->has('listings', 4));
});

test('partial reload untuk polling hanya mengirim prop yang diminta', function () {
    produkDenganStok(12);
    $user = User::factory()->role(Role::Staf)->create();

    $version = $this->actingAs($user)->get(route('marketplaces.index'))->viewData('page')['version'];

    $this->actingAs($user)
        ->get(route('marketplaces.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'Marketplaces/Index',
            'X-Inertia-Partial-Data' => 'listings',
        ])
        ->assertOk()
        ->assertJsonPath('props.listings.0.central_qty', 12)
        ->assertJsonMissingPath('props.marketplaces');
});
