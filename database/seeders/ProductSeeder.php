<?php

namespace Database\Seeders;

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Models\Marketplace;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductSeeder extends Seeder
{
    /**
     * 50 produk dummy Toko Kirana (fashion muslim + kosmetik) dari database/seeders/data/products.php,
     * lengkap dengan stok, listing di 3 toko simulasi, dan satu baris audit 'initial' per produk.
     *
     * Catatan: seeder menulis stok langsung (bukan lewat StockService) karena ini data awal,
     * tetapi tetap mencatat stock_movements agar audit log lengkap sejak awal.
     */
    public function run(): void
    {
        $owner = User::where('role', Role::Owner)->firstOrFail();
        $marketplaces = Marketplace::all();

        DB::transaction(function () use ($owner, $marketplaces) {
            foreach ($this->products() as [$sku, $name, $category, $price, $quantity, $minStock]) {
                $product = Product::create([
                    'sku' => $sku,
                    'name' => $name,
                    'category' => $category,
                    'price' => $price,
                    'min_stock' => $minStock,
                ]);

                $product->stock()->create(['quantity' => $quantity]);

                foreach ($marketplaces as $marketplace) {
                    $product->listings()->create([
                        'marketplace_id' => $marketplace->id,
                        'synced_qty' => $quantity,
                        'is_listed' => true,
                        'synced_at' => now(),
                    ]);
                }

                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $owner->id,
                    'source' => MovementSource::Initial,
                    'qty_before' => 0,
                    'qty_after' => $quantity,
                    'delta' => $quantity,
                    'note' => 'Stok awal (data dummy seeder)',
                ]);
            }
        });
    }

    /** @return list<array{string, string, string, int, int, int}> [SKU, nama, kategori, harga Rupiah, stok awal, stok minimum] */
    private function products(): array
    {
        return require __DIR__.'/data/products.php';
    }
}
