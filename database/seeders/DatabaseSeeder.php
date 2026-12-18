<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Semua data di sini dummy (tech.md §8 S17). */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            MarketplaceSeeder::class,
            ProductSeeder::class, // butuh user Owner dan marketplace
            DemoOrderSeeder::class, // pesanan dummy 7 hari, lewat OrderService
        ]);
    }
}
