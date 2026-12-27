<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Akun demo dan katalog dummy (tech.md §8 S17). Tidak ada toko atau pesanan di sini:
     * toko dihubungkan dari halaman Integrasi Shopify dan pesanan ditarik dari sana.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            ProductSeeder::class, // butuh user Owner
        ]);
    }
}
