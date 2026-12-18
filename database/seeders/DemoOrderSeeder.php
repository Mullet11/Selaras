<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Exceptions\OrderRejectedException;
use App\Models\Marketplace;
use App\Models\MarketplaceListing;
use App\Models\Stock;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Pesanan DUMMY 7 hari terakhir agar grafik dasbor punya data (tech.md §8 S17: semua data seeder dummy).
 *
 * Pesanan dibuat lewat OrderService, bukan insert langsung, jadi stok, audit log, dan ketiga toko
 * tetap konsisten. Waktu "dimundurkan" dengan Carbon::setTestNow agar tanggalnya tersebar.
 */
class DemoOrderSeeder extends Seeder
{
    public function run(OrderService $orders): void
    {
        mt_srand(20261217);

        $staf = User::where('role', Role::Staf)->orderBy('id')->first();
        $admin = User::where('role', Role::AdminGudang)->orderBy('id')->first();
        $marketplaces = Marketplace::where('is_active', true)->orderBy('id')->get();

        if (! $staf || ! $admin || $marketplaces->isEmpty()) {
            return; // butuh UserSeeder, MarketplaceSeeder, ProductSeeder
        }

        $realNow = Carbon::now();
        $count = 0;

        try {
            for ($daysAgo = 6; $daysAgo >= 0; $daysAgo--) {
                $perDay = mt_rand(4, 9);

                for ($i = 0; $i < $perDay; $i++) {
                    $at = $realNow->copy()->subDays($daysAgo)->setTime(mt_rand(8, 20), mt_rand(0, 59), mt_rand(0, 59));
                    if ($at->greaterThan($realNow)) {
                        $at = $realNow->copy()->subMinutes(mt_rand(5, 120));
                    }
                    Carbon::setTestNow($at);

                    $marketplace = $marketplaces[mt_rand(0, $marketplaces->count() - 1)];
                    $items = $this->pickItems($marketplace->id);
                    if ($items === []) {
                        continue;
                    }

                    try {
                        $order = $orders->place($marketplace, $items, $staf, (string) Str::uuid());
                        $count++;
                    } catch (OrderRejectedException) {
                        continue;
                    }

                    // Sesekali dibatalkan atau diretur, agar daftar pesanan punya contoh status lain
                    $roll = mt_rand(1, 100);
                    if ($roll <= 6 || $roll >= 97) {
                        Carbon::setTestNow($at->copy()->addMinutes(mt_rand(10, 90))->min($realNow));
                        $roll <= 6 ? $orders->cancel($order, $admin) : $orders->return($order, $admin);
                    }
                }
            }
        } finally {
            Carbon::setTestNow();
        }

        $this->command?->info("DemoOrderSeeder: {$count} pesanan dummy dibuat.");
    }

    /** 1–3 produk yang tayang di toko itu dan stoknya masih longgar (≥ 15), masing-masing 1–3 barang. */
    private function pickItems(int $marketplaceId): array
    {
        $candidates = MarketplaceListing::where('marketplace_id', $marketplaceId)
            ->where('is_listed', true)
            ->whereIn('product_id', Stock::where('quantity', '>=', 15)->pluck('product_id'))
            ->orderBy('product_id')
            ->pluck('product_id')
            ->all();

        if ($candidates === []) {
            return [];
        }

        $items = [];
        $lines = min(mt_rand(1, 3), count($candidates));
        while (count($items) < $lines) {
            $productId = $candidates[mt_rand(0, count($candidates) - 1)];
            $items[$productId] = ['product_id' => $productId, 'qty' => mt_rand(1, 3)];
        }

        return array_values($items);
    }
}
