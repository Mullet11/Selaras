<?php

namespace Database\Seeders;

use App\Models\Marketplace;
use Illuminate\Database\Seeder;

class MarketplaceSeeder extends Seeder
{
    /** Tiga toko simulasi. Nama diberi "(simulasi)" agar jelas tidak terhubung ke toko asli. */
    public function run(): void
    {
        $marketplaces = [
            ['code' => 'shopee', 'name' => 'Shopee (simulasi)'],
            ['code' => 'tokopedia', 'name' => 'Tokopedia (simulasi)'],
            ['code' => 'tiktok', 'name' => 'TikTok Shop (simulasi)'],
        ];

        foreach ($marketplaces as $marketplace) {
            Marketplace::updateOrCreate(['code' => $marketplace['code']], $marketplace + ['is_active' => true]);
        }
    }
}
